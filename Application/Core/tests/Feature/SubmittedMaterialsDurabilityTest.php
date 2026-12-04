<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Ramsey\Uuid\Uuid;
use Symfony\Component\Process\InputStream;
use Symfony\Component\Process\Process;
use Tests\Concerns\AuthenticatesAccounts;
use Tests\Concerns\CreatesRecoveryPublication;
use Tests\Support\PdfFixture;
use Tests\TestCase;

class SubmittedMaterialsDurabilityTest extends TestCase
{
    use AuthenticatesAccounts, CreatesRecoveryPublication;

    public function test_killed_verifier_leaves_protected_incomplete_intent_and_can_be_cancelled(): void
    {
        $this->exercise('pending');
    }

    public function test_kill_before_event_commit_rolls_back_event_but_retains_capture_intent(): void
    {
        $this->exercise('before-commit');
    }

    public function test_lost_response_after_commit_replays_exact_event_and_settles_once(): void
    {
        $this->exercise('after-commit');
    }

    private function exercise(string $mode): void
    {
        $this->assertSame('resumefolio_core_test', DB::selectOne('SELECT DATABASE() AS name')->name);
        $this->assertSame(0, DB::transactionLevel());
        $this->withoutMiddleware(ThrottleRequests::class);
        $f = $this->recoveryPublication(false);
        $owner = $f['owner'];
        $worker = null;
        $input = null;
        $disk = Storage::disk('local');
        $sentinel = 'submission-durability-tests/'.Uuid::uuid7().'/unrelated.txt';
        $disk->put($sentinel, 'Unrelated retained bytes');
        try {
            $app = $this->postJson('/resumes/'.$f['resume'].'/submission-contexts', ['operationId' => (string) Uuid::uuid7(), 'company' => 'Synthetic durable company', 'opportunityTitle' => 'Synthetic role'])->assertCreated()->json('application');
            $path = '/resumes/'.$f['resume'].'/submission-contexts/'.$app['id'];
            $body = PdfFixture::body();
            $ticket = $this->postJson('/account/storage-reservations', ['operationId' => (string) Uuid::uuid7(), 'category' => 'pdf', 'bytes' => strlen($body)])->assertOk()->json('reservation');
            $ticket = $this->call('PUT', '/account/storage-reservations/'.$ticket['id'].'/content', [], [], [], ['CONTENT_TYPE' => 'application/octet-stream', 'HTTP_ACCEPT' => 'application/json', 'CONTENT_LENGTH' => (string) strlen($body)], $body)->assertOk()->json('reservation');
            $artifact = $this->postJson('/media/pdfs', ['reservationId' => $ticket['id'], 'expectedVersion' => $ticket['version'], 'name' => 'exact-durable.pdf', 'locale' => 'en'])->assertCreated()->json('artifact.id');
            $review = $this->postJson($path.'/review', ['expectedVersion' => 1, 'locale' => 'en', 'resumeMode' => 'uploaded', 'resumeArtifactId' => $artifact, 'coverLetterKind' => 'text', 'actualCoverLetter' => " Exact durable letter.\n ",
                'supportingArtifactIds' => [], 'submittedAt' => '2026-12-04T12:00:00Z', 'submittedTimezone' => 'Europe/Berlin', 'channel' => 'manual'])->assertOk()->json('review.captureReview');
            $command = ['operationId' => (string) Uuid::uuid7(), 'captureReview' => $review, 'confirmedActual' => true];
            $before = DB::table('storage_accounts')->where('scope', 'user')->where('subject_key', $owner->getAuthIdentifier())->sole();
            $context = $this->contextFor($owner);
            $input = new InputStream;
            $worker = new Process([PHP_BINARY, base_path('tests/Support/submission-capture-worker.php')], base_path(), null, $input, 30);
            $worker->start();
            $input->write(json_encode(['mode' => $mode, 'user' => $owner->getAuthIdentifier(), 'resume' => $f['resume'], 'application' => $app['id'], 'command' => $command,
                'context' => [$context->generation, $context->passwordFingerprint, $context->factorProof, $context->passwordConfirmedAt, $context->startedAt, $context->lastSeenAt]], JSON_THROW_ON_ERROR)."\n");
            $barrier = $mode === 'after-commit' ? 'committed:' : 'holding:'.($mode === 'pending' ? '0' : '1');
            $this->assertTrue($worker->waitUntil(fn ($type, $output) => str_contains($output, $barrier)), $worker->getErrorOutput().$worker->getOutput());
            $this->assertTrue($worker->isRunning());
            $this->assertSame($mode === 'after-commit' ? 1 : 0, DB::table('submission_events')->where('owner_id', $owner->id)->count());
            $this->assertSame(1, DB::table('submission_capture_artifacts')->where('owner_id', $owner->id)->count());
            if ($mode !== 'before-commit') {
                $this->getJson('/media/'.$artifact.'/retirement')->assertOk()->assertJsonPath('outcome', 'held_reference');
            }
            $worker->signal(9);
            $worker->wait();
            $this->getJson('/media/'.$artifact.'/retirement')->assertOk()->assertJsonPath('outcome', 'held_reference');
            $capture = $this->postJson($path.'/captures', $command)->assertOk()->assertJsonPath('capture.state', $mode === 'after-commit' ? 'complete' : 'processing')->json('capture');
            $this->postJson($path.'/captures/'.$capture['id'].'/reconcile')->assertOk();
            $this->postJson($path.'/captures/'.$capture['id'].'/reconcile')->assertOk();
            $this->assertSame(0, DB::table('storage_references')->where('owner_id', $owner->id)->where('consumer_type', 'submission_capture')->count());
            $this->assertSame(1, DB::table('audit_events')->where('actor_id', $owner->id)->where('event_type', 'submission.references_settled')->count());
            if ($mode === 'after-commit') {
                $this->postJson($path.'/captures', $command)->assertOk()->assertJsonPath('capture.eventId', $capture['eventId']);
                $this->getJson($path.'/events/'.$capture['eventId'])->assertOk()->assertJsonPath('event.material.actualCoverLetter', " Exact durable letter.\n ");
                $this->get($path.'/events/'.$capture['eventId'].'/files/'.$artifact)->assertOk()->assertContent($body);
            }
            $this->get('/media/'.$artifact.'/content')->assertOk()->assertContent($body);
            $this->assertSame($mode === 'after-commit' ? 1 : 0, DB::table('submission_events')->where('owner_id', $owner->id)->count());
            $after = DB::table('storage_accounts')->where('scope', 'user')->where('subject_key', $owner->getAuthIdentifier())->sole();
            $this->assertSame($before->used_bytes, $after->used_bytes);
            $this->assertSame($before->reserved_bytes, $after->reserved_bytes);
            $this->assertSame('Unrelated retained bytes', $disk->get($sentinel));
        } finally {
            $worker?->stop();
            $input?->close();
            $ids = DB::table('storage_reservations')->where('owner_id', $owner->id)->pluck('id');
            DB::transaction(function () use ($owner) {
                $global = DB::table('storage_accounts')->where('scope', 'global')->where('subject_key', 'core')->lockForUpdate()->sole();
                $account = DB::table('storage_accounts')->where('scope', 'user')->where('subject_key', $owner->getAuthIdentifier())->lockForUpdate()->first();
                if ($account) {
                    DB::table('storage_accounts')->where('scope', 'global')->where('subject_key', 'core')->update(['used_bytes' => (int) $global->used_bytes - (int) $account->used_bytes, 'reserved_bytes' => (int) $global->reserved_bytes - (int) $account->reserved_bytes, 'version' => (int) $global->version + 1]);
                }
                foreach (['storage_references', 'submission_outbox', 'submission_capture_artifacts', 'submission_artifacts', 'submission_captures', 'submission_events', 'applications',
                    'publication_artifacts', 'publication_youtube_links', 'live_publications', 'generated_publication_pdfs', 'publication_revisions', 'resume_artifacts', 'resume_download_settings', 'resume_drafts', 'resumes', 'pdf_admissions', 'artifacts', 'storage_reservations'] as $table) {
                    DB::table($table)->where('owner_id', $owner->id)->delete();
                }
                DB::table('storage_accounts')->where('scope', 'user')->where('subject_key', $owner->getAuthIdentifier())->delete();
                DB::table('audit_events')->where('actor_id', $owner->id)->delete();
                DB::table('profiles')->where('owner_id', $owner->id)->delete();
                User::query()->whereKey($owner->id)->delete();
            });
            foreach ($ids as $reservation) {
                $disk->deleteDirectory('reservations/'.Uuid::fromBytes($reservation));
            }
            $disk->delete($sentinel);
        }
    }
}
