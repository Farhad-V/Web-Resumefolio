<?php

namespace Tests\Feature;

use App\Services\GeneratedPublicationPdfs;
use App\Services\PublishesResumes;
use App\Services\ResumeDrafts;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Ramsey\Uuid\Uuid;
use Symfony\Component\Process\InputStream;
use Symfony\Component\Process\Process;
use Tests\Concerns\AuthenticatesAccounts;
use Tests\Concerns\CreatesRecoveryPublication;
use Tests\Support\PdfFixture;
use Tests\TestCase;

class AtomicPublicationDurabilityTest extends TestCase
{
    use AuthenticatesAccounts, CreatesRecoveryPublication;

    public function test_process_kill_before_commit_rolls_back_the_entire_publication(): void
    {
        $this->exercise('before-commit');
    }

    public function test_lost_response_after_commit_replays_without_duplicating_or_rewinding_history(): void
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
        $sentinel = 'publication-durability-tests/'.Uuid::uuid7().'/unrelated.txt';
        $disk->put($sentinel, 'Preserve unrelated synthetic bytes');
        try {
            $oldPdf = app(GeneratedPublicationPdfs::class)->generate($owner, $context, $f['resume'], $f['publication'], (string) Uuid::uuid7())['rendition'];
            $oldBody = $this->get($f['path'].'/media/'.$oldPdf['artifactId'])->assertOk()->getContent();
            $oldSnapshot = app(PublishesResumes::class)->historical($owner, $context, $f['resume'], $f['publication'])['snapshot'];
            $body = PdfFixture::body();
            $ticket = $this->postJson('/account/storage-reservations', ['operationId' => (string) Uuid::uuid7(), 'category' => 'pdf', 'bytes' => strlen($body)])->assertOk()->json('reservation');
            $ticket = $this->call('PUT', '/account/storage-reservations/'.$ticket['id'].'/content', [], [], [], ['CONTENT_TYPE' => 'application/octet-stream', 'HTTP_ACCEPT' => 'application/json', 'CONTENT_LENGTH' => (string) strlen($body)], $body)->assertOk()->json('reservation');
            $artifact = $this->postJson('/media/pdfs', ['reservationId' => $ticket['id'], 'expectedVersion' => $ticket['version'], 'name' => 'publication-evidence.pdf', 'locale' => 'en'])->assertCreated()->json('artifact.id');
            app(ResumeDrafts::class)->save($owner, $f['resume'], 'en', 2, [['id' => (string) Uuid::uuid7(), 'text' => 'Second exact publication.']], $context, [$artifact], []);
            $review = app(PublishesResumes::class)->review($owner, $context, $f['resume'], 'en');
            $command = ['operationId' => (string) Uuid::uuid7(), 'reviewToken' => $review['reviewToken'], 'confirmed' => true, 'displayName' => 'Synthetic Durable Person', 'contactMethod' => 'durable@fixture.invalid'];
            $before = DB::table('storage_accounts')->where('scope', 'user')->where('subject_key', $owner->getAuthIdentifier())->sole();
            $stream = new InputStream;
            $process = new Process([PHP_BINARY, base_path('tests/Support/atomic-publication-worker.php')], base_path(), null, $stream, 30);
            $process->start();
            $stream->write(json_encode(['mode' => $mode, 'user' => $owner->getAuthIdentifier(), 'resume' => $f['resume'], 'command' => $command,
                'context' => [$context->generation, $context->passwordFingerprint, $context->factorProof, $context->passwordConfirmedAt, $context->startedAt, $context->lastSeenAt]], JSON_THROW_ON_ERROR)."\n");
            $this->assertTrue($process->waitUntil(fn ($type, $output) => str_contains($output, 'ready')), $process->getErrorOutput());
            $stream->write("go\n");
            $this->assertTrue($process->waitUntil(fn ($type, $output) => str_contains($output, 'crash-point:')), $process->getErrorOutput().$process->getOutput());
            $this->assertStringContainsString('crash-point:'.($mode === 'before-commit' ? '1' : '0'), $process->getOutput());
            // Independent connection observes only the original publication before commit.
            $this->assertSame($mode === 'before-commit' ? 1 : 2, DB::table('publication_revisions')->where('owner_id', $owner->id)->count());
            $process->signal(9);
            $process->wait();
            $this->assertTrue($process->hasBeenSignaled());
            $this->assertSame(9, $process->getTermSignal());
            $expected = $mode === 'before-commit' ? 1 : 2;
            $this->assertSame($expected, DB::table('publication_revisions')->where('owner_id', $owner->id)->count());
            $this->assertSame($expected, DB::table('audit_events')->where('actor_id', $owner->id)->where('event_type', 'resume.publication_created')->count());
            $this->assertSame($expected, DB::table('publication_artifacts')->where('owner_id', $owner->id)->count());
            $this->assertSame($expected, DB::table('storage_references')->where('owner_id', $owner->id)->where('consumer_type', 'publication')->count());
            if ($mode === 'before-commit') {
                $this->assertDatabaseHas('live_publications', ['owner_id' => $owner->id, 'publication_id' => Uuid::fromString($f['publication'])->getBytes(), 'version' => 1]);
                $this->assertDatabaseMissing('publication_revisions', ['owner_id' => $owner->id, 'operation_id' => Uuid::fromString($command['operationId'])->getBytes()]);
            }
            $result = app(PublishesResumes::class)->publish($owner, $context, $f['resume'], 'en', $command);
            $this->assertSame($mode === 'before-commit', $result['created']);
            $second = $result['publication'];
            $this->assertSame(2, $second['revision']);
            $this->assertSame('Second exact publication.', $second['snapshot']['entries'][0]['text']);
            $this->assertSame(hash('sha256', $body), $second['snapshot']['files'][0]['sha256']);
            $this->assertSame($artifact, $second['snapshot']['files'][0]['id']);
            $this->assertDatabaseHas('storage_references', ['owner_id' => $owner->id, 'consumer_type' => 'publication', 'consumer_id' => Uuid::fromString($second['id'])->getBytes(), 'reservation_id' => Uuid::fromString($ticket['id'])->getBytes()]);
            app(ResumeDrafts::class)->save($owner, $f['resume'], 'en', 3, [['id' => (string) Uuid::uuid7(), 'text' => 'Third later publication.']], $context, [], []);
            $review = app(PublishesResumes::class)->review($owner, $context, $f['resume'], 'en');
            $third = app(PublishesResumes::class)->publish($owner, $context, $f['resume'], 'en', [...$command, 'operationId' => (string) Uuid::uuid7(), 'reviewToken' => $review['reviewToken']])['publication'];
            $replay = app(PublishesResumes::class)->publish($owner, $context, $f['resume'], 'en', $command);
            $this->assertFalse($replay['created']);
            $this->assertEquals($second, $replay['publication']);
            $this->assertDatabaseHas('live_publications', ['owner_id' => $owner->id, 'publication_id' => Uuid::fromString($third['id'])->getBytes(), 'version' => 3]);
            $this->assertSame(3, DB::table('publication_revisions')->where('owner_id', $owner->id)->count());
            $this->assertSame(3, DB::table('audit_events')->where('actor_id', $owner->id)->where('event_type', 'resume.publication_created')->count());
            $this->assertSame(2, DB::table('publication_artifacts')->where('owner_id', $owner->id)->count());
            $this->assertSame(2, DB::table('storage_references')->where('owner_id', $owner->id)->where('consumer_type', 'publication')->count());
            $this->assertSame($oldSnapshot, app(PublishesResumes::class)->historical($owner, $context, $f['resume'], $f['publication'])['snapshot']);
            $this->get($f['path'].'/media/'.$oldPdf['artifactId'])->assertContent($oldBody);
            $this->get('/resumes/'.$f['resume'].'/publications/'.$second['id'].'/media/'.$artifact)->assertOk()->assertContent($body);
            $this->assertSame('Preserve unrelated synthetic bytes', $disk->get($sentinel));
            $after = DB::table('storage_accounts')->where('scope', 'user')->where('subject_key', $owner->getAuthIdentifier())->sole();
            $this->assertSame((int) $before->used_bytes, (int) $after->used_bytes);
            $this->assertSame((int) $before->reserved_bytes, (int) $after->reserved_bytes);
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
