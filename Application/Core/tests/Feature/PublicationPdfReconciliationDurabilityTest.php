<?php

namespace Tests\Feature;

use App\Services\StorageReservations;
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

class PublicationPdfReconciliationDurabilityTest extends TestCase
{
    use AuthenticatesAccounts, CreatesRecoveryPublication;

    public function test_kill_before_unlink_retains_committed_fence_and_replays_once(): void
    {
        $this->exercise('before-unlink');
    }

    public function test_kill_after_unlink_preserves_charge_until_absence_checked_retry(): void
    {
        $this->exercise('after-unlink');
    }

    public function test_lost_result_after_cleanup_commit_replays_without_another_refund(): void
    {
        $this->exercise('after-commit');
    }

    public function test_supported_live_producer_with_changed_worker_path_cannot_receive_after_explicit_fence(): void
    {
        $this->exercise('before-receive');
    }

    public function test_actual_receiving_lease_denies_cleanup_despite_expiry_until_worker_is_killed(): void
    {
        $this->exercise('in-receive');
    }

    public function test_live_late_attacher_cannot_publish_an_orphan_after_its_explicit_retirement(): void
    {
        $this->exercise('after-admission');
    }

    private function exercise(string $mode): void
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
        $sentinel = 'publication-reconciliation-tests/'.Uuid::uuid7().'/unrelated.txt';
        $disk->put($sentinel, 'Retain unrelated reconciliation bytes');
        $producer = in_array($mode, ['before-receive', 'in-receive', 'after-admission'], true);
        try {
            $input = ['mode' => $mode, 'user' => $owner->getAuthIdentifier(), 'resume' => $f['resume'], 'publication' => $f['publication'], 'operation' => (string) Uuid::uuid7(),
                'context' => [$context->generation, $context->passwordFingerprint, $context->factorProof, $context->passwordConfirmedAt, $context->startedAt, $context->lastSeenAt]];
            if (! $producer) {
                $receipt = app(StorageReservations::class)->beginPublicationPdf($owner, $context, $f['resume'], $f['publication'], (string) Uuid::uuid7());
                $body = PdfFixture::body();
                $this->call('PUT', '/account/storage-reservations/'.$receipt['reservationId'].'/content', [], [], [], ['CONTENT_TYPE' => 'application/octet-stream', 'HTTP_ACCEPT' => 'application/json', 'CONTENT_LENGTH' => (string) strlen($body)], $body)->assertOk();
                $path = $f['path'].'/pdfs/'.$receipt['id'].'/reconciliation';
                $preview = $this->getJson($path)->assertOk()->json();
                $command = ['operationId' => $preview['operationId'], 'reviewToken' => $preview['reviewToken'], 'confirmed' => true];
                $input += ['rendition' => $receipt['id'], 'command' => $command];
                $before = DB::table('storage_accounts')->where('scope', 'global')->sole();
            }
            $stream = new InputStream;
            $worker = new Process([PHP_BINARY, base_path('tests/Support/publication-pdf-reconciliation-worker.php')], base_path(), null, $stream, 30);
            $worker->start();
            $stream->write(json_encode($input, JSON_THROW_ON_ERROR)."\n");
            $this->assertTrue($worker->waitUntil(fn ($type, $output) => str_contains($output, 'ready')), $worker->getErrorOutput());
            $stream->write("go\n");
            $level = in_array($mode, ['before-unlink', 'after-unlink'], true) ? 1 : 0;
            $this->assertTrue($worker->waitUntil(fn ($type, $output) => str_contains($output, 'holding:'.$level)), $worker->getErrorOutput().$worker->getOutput());
            $this->assertTrue($worker->isRunning());
            if ($producer) {
                $row = DB::table('generated_publication_pdfs')->where('owner_id', $owner->id)->sole();
                $path = $f['path'].'/pdfs/'.Uuid::fromBytes($row->id).'/reconciliation';
                if ($mode === 'in-receive') {
                    DB::table('storage_reservations')->where('id', $row->reservation_id)->update(['expires_at' => now()->subHour()]);
                    $this->getJson($path)->assertStatus(429);
                    $this->assertSame(0, DB::table('publication_pdf_reconciliations')->where('owner_id', $owner->id)->count());
                    $worker->signal(9);
                    $worker->wait();
                    $this->assertSame(9, $worker->getTermSignal());
                } elseif ($mode === 'before-receive') {
                    $this->postJson($f['path'].'/pdfs/'.Uuid::fromBytes($row->id).'/recovery')->assertStatus(429);
                    $lock = 'publication-pdf-workers/'.$owner->getAuthIdentifier().'/'.$f['publication'].'.lock';
                    $this->assertTrue($disk->move($lock, $lock.'.legacy'));
                    $this->postJson($f['path'].'/pdfs/'.Uuid::fromBytes($row->id).'/recovery')->assertConflict();
                }
                $before = DB::table('storage_accounts')->where('scope', 'global')->sole();
                $preview = $this->getJson($path)->assertOk()->assertJsonPath('outcome', $mode === 'after-admission' ? 'eligible_orphan' : 'eligible_unadmitted')->json();
                $command = ['operationId' => $preview['operationId'], 'reviewToken' => $preview['reviewToken'], 'confirmed' => true];
                $result = $this->postJson($path, $command)->assertOk()->assertJsonPath('outcome', $mode === 'after-admission' ? 'orphan_preserved' : 'released')->json();
                if ($mode === 'after-admission') {
                    $artifact = $result['artifact'];
                    $this->get('/media/'.$artifact['id'].'/content')->assertOk();
                    $this->postJson('/media/'.$artifact['id'].'/retirement', ['expectedVersion' => $artifact['version']])->assertOk()->assertJsonPath('outcome', 'deleted');
                }
                if ($mode !== 'in-receive') {
                    $stream->write("continue\n");
                    $this->assertSame(0, $worker->wait(), $worker->getErrorOutput());
                    $this->assertSame(1, preg_match('/^result:(.+)$/m', $worker->getOutput(), $matches), $worker->getOutput());
                    $this->assertSame(409, json_decode($matches[1], true, flags: JSON_THROW_ON_ERROR)['status']);
                }
                $reservationId = (string) Uuid::fromBytes($row->reservation_id);
                $after = DB::table('storage_accounts')->where('scope', 'global')->sole();
                $this->assertSame(0, (int) DB::table('storage_accounts')->where('scope', 'user')->where('subject_key', $owner->getAuthIdentifier())->value('used_bytes'));
                $this->assertSame(0, (int) DB::table('storage_accounts')->where('scope', 'user')->where('subject_key', $owner->getAuthIdentifier())->value('reserved_bytes'));
            } else {
                $reservationId = $receipt['reservationId'];
                $this->assertDatabaseHas('publication_pdf_reconciliations', ['owner_id' => $owner->id, 'phase' => $mode === 'after-commit' ? 'released' : 'fenced']);
                $this->assertSame($mode === 'before-unlink', $disk->exists('reservations/'.$reservationId.'/payload'));
                $worker->signal(9);
                $worker->wait();
                $this->assertSame(9, $worker->getTermSignal());
                $this->postJson($path, $command)->assertOk()->assertJsonPath('outcome', 'released');
                $after = DB::table('storage_accounts')->where('scope', 'global')->sole();
                $this->assertSame((int) $before->used_bytes - strlen($body), (int) $after->used_bytes);
                $this->assertSame((int) $before->reserved_bytes, (int) $after->reserved_bytes);
            }
            $this->postJson($path, $command)->assertOk();
            $this->assertFalse($disk->exists('reservations/'.$reservationId.'/payload'));
            $this->assertSame(0, DB::table('publication_artifacts')->where('owner_id', $owner->id)->count());
            $this->assertDatabaseHas('live_publications', ['owner_id' => $owner->id, 'publication_id' => Uuid::fromString($f['publication'])->getBytes(), 'version' => 1]);
            $this->assertSame('Retain unrelated reconciliation bytes', $disk->get($sentinel));
            $final = DB::table('storage_accounts')->where('scope', 'global')->sole();
            $this->assertSame((int) $after->used_bytes, (int) $final->used_bytes);
            $this->assertSame((int) $after->reserved_bytes, (int) $final->reserved_bytes);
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
                foreach (['publication_pdf_reconciliations', 'storage_references', 'publication_artifacts', 'publication_youtube_links', 'live_publications', 'generated_publication_pdfs', 'publication_revisions',
                    'resume_artifacts', 'resume_download_settings', 'resume_drafts', 'resumes', 'pdf_admissions', 'artifact_retirements', 'artifacts', 'storage_reservations'] as $table) {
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
