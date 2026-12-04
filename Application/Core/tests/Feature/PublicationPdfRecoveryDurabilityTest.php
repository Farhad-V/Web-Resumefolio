<?php

namespace Tests\Feature;

use App\Services\GeneratedPublicationPdfs;
use App\Services\PublishesResumes;
use App\Services\ResumeDrafts;
use App\Services\StorageReservations;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Ramsey\Uuid\Uuid;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Symfony\Component\Process\InputStream;
use Symfony\Component\Process\Process;
use Tests\Concerns\AuthenticatesAccounts;
use Tests\Concerns\CreatesRecoveryPublication;
use Tests\TestCase;

// Committed synthetic records and a separate killed process, not savepoint-only evidence.
class PublicationPdfRecoveryDurabilityTest extends TestCase
{
    use AuthenticatesAccounts, CreatesRecoveryPublication;

    public function test_killed_generator_before_render_can_be_fenced_without_releasing_its_charge(): void
    {
        $this->exercise('before-render');
    }

    public function test_killed_generator_after_admission_keeps_its_bytes_and_prior_publication(): void
    {
        $this->exercise('after-admission');
    }

    public function test_lost_result_after_commit_replays_once_without_downgrading_available_output(): void
    {
        $this->exercise('after-commit');
    }

    private function exercise(string $mode): void
    {
        $this->assertSame('resumefolio_core_test', DB::selectOne('SELECT DATABASE() AS name')->name);
        $this->assertSame(0, DB::transactionLevel());
        $f = $this->recoveryPublication(false);
        $owner = $f['owner'];
        $context = $this->contextFor($owner);
        $process = null;
        $stream = null;
        $disk = Storage::disk('local');
        $sentinel = 'publication-recovery-tests/'.Uuid::uuid7().'/unrelated.txt';
        $disk->put($sentinel, 'Retain unrelated synthetic bytes');
        try {
            $oldPdf = app(GeneratedPublicationPdfs::class)->generate($owner, $context, $f['resume'], $f['publication'], (string) Uuid::uuid7())['rendition'];
            $oldBody = $this->get($f['path'].'/media/'.$oldPdf['artifactId'])->assertOk()->getContent();
            app(ResumeDrafts::class)->save($owner, $f['resume'], 'en', 2, [['id' => (string) Uuid::uuid7(), 'text' => 'Second exact retained publication.']], $context);
            $review = app(PublishesResumes::class)->review($owner, $context, $f['resume'], 'en');
            $next = app(PublishesResumes::class)->publish($owner, $context, $f['resume'], 'en', ['operationId' => (string) Uuid::uuid7(), 'reviewToken' => $review['reviewToken'],
                'confirmed' => true, 'displayName' => 'Synthetic Recovery Person', 'contactMethod' => 'recovery@fixture.invalid'])['publication'];
            $operation = (string) Uuid::uuid7();
            $stream = new InputStream;
            $process = new Process([PHP_BINARY, base_path('tests/Support/publication-pdf-worker.php')], base_path(), null, $stream, 30);
            $process->start();
            $stream->write(json_encode(['mode' => $mode, 'user' => $owner->getAuthIdentifier(), 'resume' => $f['resume'], 'publication' => $next['id'], 'operation' => $operation,
                'context' => [$context->generation, $context->passwordFingerprint, $context->factorProof, $context->passwordConfirmedAt, $context->startedAt, $context->lastSeenAt]], JSON_THROW_ON_ERROR)."\n");
            $this->assertTrue($process->waitUntil(fn ($type, $output) => str_contains($output, 'ready')), $process->getErrorOutput());
            $stream->write("go\n");
            $this->assertTrue($process->waitUntil(fn ($type, $output) => str_contains($output, 'crash-point')), $process->getErrorOutput().$process->getOutput());
            $row = DB::table('generated_publication_pdfs')->where('owner_id', $owner->id)->where('operation_id', Uuid::fromString($operation)->getBytes())->sole();
            $renditionId = (string) Uuid::fromBytes($row->id);
            $this->assertIsString($row->worker_identity);
            $before = DB::table('storage_accounts')->where('scope', 'user')->where('subject_key', $owner->getAuthIdentifier())->sole();
            if ($mode !== 'after-commit') {
                try {
                    app(StorageReservations::class)->recoverPublicationPdf($owner, $context, $f['resume'], $next['id'], $renditionId);
                    $this->fail('A live generator must exclude recovery.');
                } catch (HttpException $exception) {
                    $this->assertSame(429, $exception->getStatusCode());
                }
                $this->assertSame('processing', $row->state);
                $liveReplay = app(GeneratedPublicationPdfs::class)->generate($owner, $context, $f['resume'], $next['id'], $operation);
                $this->assertFalse($liveReplay['created']);
                $this->assertSame('processing', $liveReplay['rendition']['state']);
            } else {
                $this->assertSame('available', $row->state);
            }
            $this->assertGreaterThan(0, (int) $before->used_bytes);
            $process->signal(9);
            $process->wait();
            $result = app(StorageReservations::class)->recoverPublicationPdf($owner, $context, $f['resume'], $next['id'], $renditionId);
            $this->assertSame($mode === 'after-commit' ? 'already_terminal' : 'abandoned_preserved', $result['outcome']);
            $after = DB::table('storage_accounts')->where('scope', 'user')->where('subject_key', $owner->getAuthIdentifier())->sole();
            $this->assertSame((int) $before->used_bytes, (int) $after->used_bytes);
            $this->assertSame((int) $before->reserved_bytes, (int) $after->reserved_bytes);
            $replay = app(GeneratedPublicationPdfs::class)->generate($owner, $context, $f['resume'], $next['id'], $operation);
            $this->assertFalse($replay['created']);
            $this->assertSame($mode === 'after-commit' ? 'available' : 'failed', $replay['rendition']['state']);
            $this->assertSame(2, DB::table('generated_publication_pdfs')->where('owner_id', $owner->id)->count());
            if ($mode === 'after-admission') {
                $orphan = DB::table('artifacts')->where('owner_id', $owner->id)->where('reservation_id', $row->reservation_id)->sole();
                $this->assertSame('usable', $orphan->state);
                $this->assertFalse(DB::table('publication_artifacts')->where('publication_id', Uuid::fromString($next['id'])->getBytes())->exists());
                $this->get('/resumes/'.$f['resume'].'/publications/'.$next['id'].'/media/'.Uuid::fromBytes($orphan->id))->assertNotFound();
                $orphanBody = $this->get('/media/'.Uuid::fromBytes($orphan->id).'/content')->assertOk()->getContent();
                $this->assertSame(bin2hex($orphan->sha256), hash('sha256', $orphanBody));
                $this->putJson('/resumes/'.$f['resume'].'/drafts/en/uploaded-pdf', ['expectedVersion' => 3, 'artifactId' => (string) Uuid::fromBytes($orphan->id)])->assertUnprocessable();
            }
            if ($mode !== 'after-commit') {
                $again = app(GeneratedPublicationPdfs::class)->generate($owner, $context, $f['resume'], $next['id'], (string) Uuid::uuid7());
                $this->assertTrue($again['created']);
                $this->assertSame('available', $again['rendition']['state']);
            }
            $this->assertSame(2, DB::table('publication_artifacts')->where('owner_id', $owner->id)->where('purpose', 'generated_pdf')->count());
            $this->assertDatabaseHas('live_publications', ['publication_id' => Uuid::fromString($next['id'])->getBytes()]);
            $this->get($f['path'].'/media/'.$oldPdf['artifactId'])->assertContent($oldBody);
            $this->assertSame('Retain unrelated synthetic bytes', $disk->get($sentinel));
            $this->assertSame($mode === 'after-commit' ? 0 : 1, DB::table('audit_events')->where('actor_id', $owner->id)->where('event_type', 'resume.publication_pdf_recovered')->count());
        } finally {
            $process?->stop();
            $stream?->close();
            $ids = DB::table('storage_reservations')->where('owner_id', $owner->id)->pluck('id');
            DB::transaction(function () use ($owner) {
                $global = DB::table('storage_accounts')->where('scope', 'global')->where('subject_key', 'core')->lockForUpdate()->sole();
                $account = DB::table('storage_accounts')->where('scope', 'user')->where('subject_key', $owner->getAuthIdentifier())->lockForUpdate()->first();
                if ($account) {
                    DB::table('storage_accounts')->where('scope', 'global')->where('subject_key', 'core')->update(['used_bytes' => (int) $global->used_bytes - (int) $account->used_bytes,
                        'reserved_bytes' => (int) $global->reserved_bytes - (int) $account->reserved_bytes, 'version' => (int) $global->version + 1]);
                }
                foreach (['storage_references', 'publication_artifacts', 'publication_youtube_links', 'live_publications', 'generated_publication_pdfs', 'publication_revisions',
                    'resume_artifacts', 'resume_download_settings', 'resume_drafts', 'resumes', 'pdf_admissions', 'artifacts', 'storage_reservations'] as $table) {
                    DB::table($table)->where('owner_id', $owner->id)->delete();
                }
                DB::table('storage_accounts')->where('scope', 'user')->where('subject_key', $owner->getAuthIdentifier())->delete();
                DB::table('audit_events')->where('actor_id', $owner->id)->delete();
                DB::table('profiles')->where('owner_id', $owner->id)->delete();
                DB::table('users')->where('id', $owner->id)->delete();
            });
            foreach ($ids as $id) {
                $disk->deleteDirectory('reservations/'.Uuid::fromBytes($id));
            }
            $disk->deleteDirectory('publication-pdf-workers/'.$owner->getAuthIdentifier());
            $disk->delete($sentinel);
        }
    }
}
