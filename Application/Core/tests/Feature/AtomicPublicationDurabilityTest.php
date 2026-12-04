<?php

namespace Tests\Feature;

use App\Models\Artifact;
use App\Services\ArtifactContent;
use App\Services\GeneratedPublicationPdfs;
use App\Services\PublishesResumes;
use App\Services\ResumeDrafts;
use App\Services\StorageCapacity;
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

    public function test_live_competing_matching_commands_commit_one_exact_publication(): void
    {
        $this->competing(true);
    }

    public function test_live_competing_different_commands_reject_the_stale_loser_without_mixed_material(): void
    {
        $this->competing(false);
    }

    public function test_source_edit_and_retirement_while_bytes_are_verified_prevent_the_old_publication(): void
    {
        $this->verificationRace(false);
    }

    public function test_revocation_after_byte_verification_prevents_publication_commit(): void
    {
        $this->verificationRace(true);
    }

    private function verificationRace(bool $revoke): void
    {
        $this->assertSame('resumefolio_core_test', DB::selectOne('SELECT DATABASE() AS name')->name);
        $this->assertSame(0, DB::transactionLevel());
        $this->withoutMiddleware(ThrottleRequests::class);
        $f = $this->recoveryPublication(false);
        $owner = $f['owner'];
        $context = $this->contextFor($owner);
        $worker = null;
        $stream = null;
        $disk = Storage::disk('local');
        $sentinel = 'publication-verification-tests/'.Uuid::uuid7().'/unrelated.txt';
        $disk->put($sentinel, 'Retain unrelated verification bytes');
        try {
            $body = PdfFixture::body();
            $ticket = $this->postJson('/account/storage-reservations', ['operationId' => (string) Uuid::uuid7(), 'category' => 'pdf', 'bytes' => strlen($body)])->assertOk()->json('reservation');
            $ticket = $this->call('PUT', '/account/storage-reservations/'.$ticket['id'].'/content', [], [], [], ['CONTENT_TYPE' => 'application/octet-stream', 'HTTP_ACCEPT' => 'application/json', 'CONTENT_LENGTH' => (string) strlen($body)], $body)->assertOk()->json('reservation');
            $artifact = $this->postJson('/media/pdfs', ['reservationId' => $ticket['id'], 'expectedVersion' => $ticket['version'], 'name' => 'verified-before-commit.pdf', 'locale' => 'en'])->assertCreated()->json('artifact');
            app(ResumeDrafts::class)->save($owner, $f['resume'], 'en', 2, [['id' => (string) Uuid::uuid7(), 'text' => 'Reviewed selection before the concurrent change.']], $context, [$artifact['id']], []);
            $review = app(PublishesResumes::class)->review($owner, $context, $f['resume'], 'en');
            $command = ['operationId' => (string) Uuid::uuid7(), 'reviewToken' => $review['reviewToken'], 'confirmed' => true, 'displayName' => 'Synthetic verification owner', 'contactMethod' => 'verification@fixture.invalid'];
            $before = DB::table('storage_accounts')->where('scope', 'global')->sole();
            $stream = new InputStream;
            $worker = new Process([PHP_BINARY, base_path('tests/Support/publication-contender.php')], base_path(), null, $stream, 30);
            $worker->start();
            $stream->write(json_encode(['hold' => false, 'verificationHold' => true, 'user' => $owner->getAuthIdentifier(), 'resume' => $f['resume'], 'command' => $command,
                'context' => [$context->generation, $context->passwordFingerprint, $context->factorProof, $context->passwordConfirmedAt, $context->startedAt, $context->lastSeenAt]], JSON_THROW_ON_ERROR)."\n");
            $this->assertTrue($worker->waitUntil(fn ($type, $output) => str_contains($output, 'ready')), $worker->getErrorOutput());
            $stream->write("go\n");
            $this->assertTrue($worker->waitUntil(fn ($type, $output) => str_contains($output, 'verified:')), $worker->getErrorOutput().$worker->getOutput());
            $this->assertStringContainsString('verified:0', $worker->getOutput());
            $this->assertTrue($worker->isRunning());
            if ($revoke) {
                DB::table('users')->where('id', $owner->id)->increment('session_generation');
                $this->assertSame($body, $disk->get('reservations/'.$ticket['id'].'/payload'));
            } else {
                app(ResumeDrafts::class)->save($owner, $f['resume'], 'en', 3, [['id' => (string) Uuid::uuid7(), 'text' => 'Current source after removing the old selection.']], $context, [], []);
                $this->postJson('/media/'.$artifact['id'].'/retirement', ['expectedVersion' => $artifact['version']])->assertOk()->assertJsonPath('outcome', 'deleted');
                $this->assertFalse($disk->exists('reservations/'.$ticket['id'].'/payload'));
            }
            $stream->write("continue\n");
            $this->assertSame(0, $worker->wait(), $worker->getErrorOutput());
            $this->assertSame(1, preg_match('/^result:(.+)$/m', $worker->getOutput(), $matches), $worker->getOutput());
            $this->assertSame($revoke ? 403 : 409, json_decode($matches[1], true, flags: JSON_THROW_ON_ERROR)['status']);
            $this->assertSame(1, DB::table('publication_revisions')->where('owner_id', $owner->id)->count());
            $this->assertSame(0, DB::table('publication_artifacts')->where('owner_id', $owner->id)->count());
            $this->assertSame(1, DB::table('audit_events')->where('actor_id', $owner->id)->where('event_type', 'resume.publication_created')->count());
            $this->assertDatabaseHas('live_publications', ['owner_id' => $owner->id, 'publication_id' => Uuid::fromString($f['publication'])->getBytes(), 'version' => 1]);
            $this->assertDatabaseHas('resume_drafts', ['owner_id' => $owner->id, 'version' => $revoke ? 3 : 4]);
            $snapshot = json_decode(DB::table('publication_revisions')->where('owner_id', $owner->id)->sole()->snapshot_json, true, flags: JSON_THROW_ON_ERROR);
            $this->assertSame('Retain exact synthetic publication content.', $snapshot['entries'][0]['text']);
            $after = DB::table('storage_accounts')->where('scope', 'global')->sole();
            $this->assertSame((int) $before->used_bytes - ($revoke ? 0 : strlen($body)), (int) $after->used_bytes);
            $this->assertSame((int) $before->reserved_bytes, (int) $after->reserved_bytes);
            $this->assertSame('Retain unrelated verification bytes', $disk->get($sentinel));
        } finally {
            $worker?->stop();
            $stream?->close();
            $ids = DB::table('storage_reservations')->where('owner_id', $owner->id)->pluck('id');
            DB::transaction(function () use ($owner) {
                $global = DB::table('storage_accounts')->where('scope', 'global')->where('subject_key', 'core')->lockForUpdate()->sole();
                $account = DB::table('storage_accounts')->where('scope', 'user')->where('subject_key', $owner->getAuthIdentifier())->lockForUpdate()->first();
                if ($account) {
                    DB::table('storage_accounts')->where('scope', 'global')->where('subject_key', 'core')->update(['used_bytes' => (int) $global->used_bytes - (int) $account->used_bytes, 'reserved_bytes' => (int) $global->reserved_bytes - (int) $account->reserved_bytes, 'version' => (int) $global->version + 1]);
                }
                foreach (['storage_references', 'publication_artifacts', 'publication_youtube_links', 'live_publications', 'generated_publication_pdfs', 'publication_revisions', 'resume_artifacts', 'resume_download_settings', 'resume_drafts', 'resumes', 'pdf_admissions', 'artifact_retirements', 'artifacts', 'storage_reservations'] as $table) {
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
            $disk->delete($sentinel);
        }
    }

    private function competing(bool $matching): void
    {
        $this->assertSame('resumefolio_core_test', DB::selectOne('SELECT DATABASE() AS name')->name);
        $this->assertSame(0, DB::transactionLevel());
        $f = $this->recoveryPublication(false);
        $owner = $f['owner'];
        $workers = [];
        $streams = [];
        $connections = [];
        $disk = Storage::disk('local');
        $sentinel = 'publication-concurrency-tests/'.Uuid::uuid7().'/unrelated.txt';
        $disk->put($sentinel, 'Preserve unrelated concurrent-test bytes');
        try {
            $context = $this->contextFor($owner);
            $body = PdfFixture::body();
            $ticket = $this->postJson('/account/storage-reservations', ['operationId' => (string) Uuid::uuid7(), 'category' => 'pdf', 'bytes' => strlen($body)])->assertOk()->json('reservation');
            $ticket = $this->call('PUT', '/account/storage-reservations/'.$ticket['id'].'/content', [], [], [], ['CONTENT_TYPE' => 'application/octet-stream', 'HTTP_ACCEPT' => 'application/json', 'CONTENT_LENGTH' => (string) strlen($body)], $body)->assertOk()->json('reservation');
            $artifact = $this->postJson('/media/pdfs', ['reservationId' => $ticket['id'], 'expectedVersion' => $ticket['version'], 'name' => 'concurrent-selection.pdf', 'locale' => 'en'])->assertCreated()->json('artifact.id');
            app(ResumeDrafts::class)->save($owner, $f['resume'], 'en', 2, [['id' => (string) Uuid::uuid7(), 'text' => 'Exact competing publication text.']], $context, [$artifact], []);
            $probe = new class(app(StorageCapacity::class)) extends ArtifactContent
            {
                public array $levels = [];

                public function verified(Artifact $artifact)
                {
                    $this->levels[] = DB::transactionLevel();

                    return parent::verified($artifact);
                }
            };
            app()->instance(ArtifactContent::class, $probe);
            $review = app(PublishesResumes::class)->review($owner, $context, $f['resume'], 'en');
            $this->assertNotEmpty($probe->levels);
            $this->assertSame([0], array_values(array_unique($probe->levels)), 'Review byte verification must not hold an SQL transaction.');
            $command = ['operationId' => (string) Uuid::uuid7(), 'reviewToken' => $review['reviewToken'], 'confirmed' => true, 'displayName' => 'Synthetic Winner', 'contactMethod' => 'winner@fixture.invalid'];
            $other = $matching ? $command : [...$command, 'operationId' => (string) Uuid::uuid7(), 'displayName' => 'Synthetic Loser', 'contactMethod' => 'loser@fixture.invalid'];
            $before = DB::table('storage_accounts')->where('scope', 'user')->where('subject_key', $owner->getAuthIdentifier())->sole();
            foreach ([$command, $other] as $index => $candidate) {
                $stream = new InputStream;
                $worker = new Process([PHP_BINARY, base_path('tests/Support/publication-contender.php')], base_path(), null, $stream, 30);
                $streams[] = $stream;
                $workers[] = $worker;
                $worker->start();
                $stream->write(json_encode(['hold' => $index === 0, 'user' => $owner->getAuthIdentifier(), 'resume' => $f['resume'], 'command' => $candidate,
                    'context' => [$context->generation, $context->passwordFingerprint, $context->factorProof, $context->passwordConfirmedAt, $context->startedAt, $context->lastSeenAt]], JSON_THROW_ON_ERROR)."\n");
                $this->assertTrue($worker->waitUntil(fn ($type, $output) => str_contains($output, 'ready')), $worker->getErrorOutput());
                $this->assertSame(1, preg_match('/ready:([0-9]+)/', $worker->getOutput(), $ready));
                $connections[] = (int) $ready[1];
                $stream->write("go\n");
                $barrier = $index === 0 ? 'holding:1' : 'attempting';
                $this->assertTrue($worker->waitUntil(fn ($type, $output) => str_contains($output, $barrier)), $worker->getErrorOutput().$worker->getOutput());
            }
            $this->assertTrue($workers[1]->isRunning());
            $this->assertStringNotContainsString('result:', $workers[1]->getOutput());
            // Observe the second same-account connection executing a locking read while
            // the first owns its uncommitted transaction, rather than relying on a delay.
            $lockingRead = false;
            $deadline = microtime(true) + 10;
            do {
                $query = DB::selectOne('SELECT INFO AS query_text FROM information_schema.PROCESSLIST WHERE ID = ?', [$connections[1]]);
                if (is_string($query?->query_text) && str_contains(strtolower($query->query_text), 'for update')) {
                    $lockingRead = true;
                    break;
                }
                usleep(10000);
            } while ($workers[1]->isRunning() && microtime(true) < $deadline);
            $this->assertTrue($lockingRead, 'The competing command must reach its locking read before the first transaction is released.');
            $this->assertSame(1, DB::table('publication_revisions')->where('owner_id', $owner->id)->count());
            $this->assertDatabaseHas('live_publications', ['owner_id' => $owner->id, 'publication_id' => Uuid::fromString($f['publication'])->getBytes(), 'version' => 1]);
            $streams[0]->write("commit\n");
            $results = [];
            foreach ($workers as $worker) {
                $this->assertSame(0, $worker->wait(), $worker->getErrorOutput());
                $this->assertSame(1, preg_match('/^result:(.+)$/m', $worker->getOutput(), $matches), $worker->getOutput());
                $results[] = json_decode($matches[1], true, flags: JSON_THROW_ON_ERROR);
            }
            $this->assertSame(201, $results[0]['status']);
            $this->assertSame($matching ? 200 : 409, $results[1]['status']);
            $this->assertStringContainsString('file-verification:0', $workers[0]->getOutput());
            foreach ($workers as $worker) {
                $this->assertDoesNotMatchRegularExpression('/(?:file-verification|verified):[1-9]/', $worker->getOutput());
            }
            $publication = $results[0]['publication'];
            if ($matching) {
                $this->assertFalse($results[1]['created']);
                $this->assertSame($publication['id'], $results[1]['publication']['id']);
            }
            $this->assertSame('Synthetic Winner', $publication['snapshot']['displayName']);
            $this->assertSame('winner@fixture.invalid', $publication['snapshot']['contactMethod']);
            $this->assertSame('Exact competing publication text.', $publication['snapshot']['entries'][0]['text']);
            $this->assertSame($artifact, $publication['snapshot']['files'][0]['id']);
            $this->assertSame(hash('sha256', $body), $publication['snapshot']['files'][0]['sha256']);
            $this->assertSame(2, DB::table('publication_revisions')->where('owner_id', $owner->id)->count());
            $this->assertSame(2, DB::table('audit_events')->where('actor_id', $owner->id)->where('event_type', 'resume.publication_created')->count());
            $this->assertSame(1, DB::table('publication_artifacts')->where('owner_id', $owner->id)->count());
            $this->assertSame(1, DB::table('storage_references')->where('owner_id', $owner->id)->where('consumer_type', 'publication')->count());
            $this->assertDatabaseHas('live_publications', ['owner_id' => $owner->id, 'publication_id' => Uuid::fromString($publication['id'])->getBytes(), 'version' => 2]);
            $this->get('/resumes/'.$f['resume'].'/publications/'.$publication['id'].'/media/'.$artifact)->assertOk()->assertContent($body);
            $this->assertSame('Retain exact synthetic publication content.', app(PublishesResumes::class)->historical($owner, $context, $f['resume'], $f['publication'])['snapshot']['entries'][0]['text']);
            $after = DB::table('storage_accounts')->where('scope', 'user')->where('subject_key', $owner->getAuthIdentifier())->sole();
            $this->assertSame((int) $before->used_bytes, (int) $after->used_bytes);
            $this->assertSame((int) $before->reserved_bytes, (int) $after->reserved_bytes);
            $this->assertSame('Preserve unrelated concurrent-test bytes', $disk->get($sentinel));
        } finally {
            foreach ($workers as $worker) {
                $worker->stop();
            }
            foreach ($streams as $stream) {
                $stream->close();
            }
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
            $disk->delete($sentinel);
        }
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
