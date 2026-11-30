<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\StorageCapacity;
use App\Services\StorageReservations;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Ramsey\Uuid\Uuid;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Symfony\Component\Process\InputStream;
use Symfony\Component\Process\Process;
use Tests\Concerns\AuthenticatesAccounts;
use Tests\TestCase;

class StorageReconciliationCrashTest extends TestCase
{
    use AuthenticatesAccounts;

    public function test_killed_copy_is_excluded_while_alive_then_reclaims_only_owned_partial_bytes(): void
    {
        $this->exercise('receive');
    }

    public function test_killed_after_unlink_retains_committed_intent_and_retry_counts_once(): void
    {
        $this->exercise('unlink');
    }

    public function test_reference_attachment_racing_cleanup_never_loses_retained_bytes(): void
    {
        $this->exercise('reference');
    }

    private function exercise(string $action): void
    {
        $this->assertSame('resumefolio_core_test', DB::selectOne('SELECT DATABASE() AS name')->name);
        $global = (array) DB::table('storage_accounts')->where('scope', 'global')->where('subject_key', 'core')->sole();
        $user = User::factory()->create();
        $service = new StorageReservations(new class extends StorageCapacity
        {
            public function snapshot(): array
            {
                return ['free' => 80 * 1024 ** 3, 'total' => 100 * 1024 ** 3];
            }
        });
        $row = $service->reserve($user, $this->contextFor($user), (string) Uuid::uuid7(), 'text', 100);
        $id = (string) Uuid::fromBytes($row->id);
        $disk = Storage::disk('local');
        $retained = 'reconciliation-test/'.$id;
        $disk->put($retained, 'unrelated retained bytes');
        $processes = [];
        $streams = [];
        try {
            if ($action !== 'receive') {
                $disk->put($row->temporaryKey(), 'owned payload');
                $row->payload_identity = app(StorageCapacity::class)->inspectTemporary($row->temporaryKey())['identity'];
                $row->expires_at = now()->subHour();
                $row->save();
                if ($action === 'unlink') {
                    $row = $service->materialize($user, $this->contextFor($user), $id);
                }
            }
            foreach ($action === 'reference' ? ['reference', 'reconcile'] : [$action] as $workerAction) {
                $stream = new InputStream;
                $process = new Process([PHP_BINARY, base_path('tests/Support/storage-reconciliation-worker.php')], base_path(), null, $stream, 20);
                $process->start();
                $stream->write(json_encode(['action' => $workerAction, 'user' => $user->getAuthIdentifier(), 'id' => $id,
                    'consumer' => (string) Uuid::uuid7(), 'version' => $row->version,
                    'context' => [(int) $user->session_generation, hash('sha256', $user->password_hash), '', now()->timestamp, now()->timestamp, now()->timestamp]], JSON_THROW_ON_ERROR)."\n");
                $processes[] = $process;
                $streams[] = $stream;
                $this->assertTrue($process->waitUntil(fn ($type, $output) => str_contains($output, 'ready')), $process->getErrorOutput());
            }
            foreach ($streams as $stream) {
                $stream->write("go\n");
            }
            if ($action === 'reference') {
                foreach ($streams as $stream) {
                    $stream->close();
                }
                foreach ($processes as $process) {
                    $this->assertSame(0, $process->wait(), $process->getErrorOutput());
                }
                $row->refresh();
                if ($row->state === 'protected') {
                    $disk->assertExists($row->temporaryKey());
                    $this->assertSame(1, DB::table('storage_references')->where('reservation_id', $row->id)->count());
                    $this->assertDatabaseHas('storage_accounts', ['scope' => 'global', 'reserved_bytes' => $global['reserved_bytes'] + 100]);
                } else {
                    $this->assertSame('released', $row->state);
                    $disk->assertMissing($row->temporaryKey());
                    $this->assertSame(0, DB::table('storage_references')->where('reservation_id', $row->id)->count());
                }
            } else {
                $process = $processes[0];
                $this->assertTrue($process->waitUntil(fn ($type, $output) => str_contains($output, 'crash-point')), $process->getErrorOutput());
                if ($action === 'receive') {
                    DB::table('storage_reservations')->where('id', $row->id)->update(['expires_at' => now()->subHour()]);
                    try {
                        $service->reconcile($user, $this->contextFor($user), $id, $row->fresh()->version, true);
                        $this->fail('A living copy worker must retain its kernel slot.');
                    } catch (HttpException $exception) {
                        $this->assertSame(429, $exception->getStatusCode());
                    }
                    $this->assertSame('partial', $disk->get($row->temporaryKey()));
                } else {
                    $disk->assertMissing($row->temporaryKey());
                    $this->assertSame('uncertain', $row->fresh()->state);
                    $this->assertTrue($row->fresh()->cleanup_requested);
                }
                $process->signal(9);
                $process->wait();
                $this->assertSame('released', $service->reconcile($user, $this->contextFor($user), $id, $row->fresh()->version, true)['outcome']);
                $this->assertSame('released', $service->reconcile($user, $this->contextFor($user), $id, 1, true)['outcome']);
                $disk->assertMissing($row->temporaryKey());
                $this->assertDatabaseHas('storage_accounts', ['scope' => 'global', 'reserved_bytes' => $global['reserved_bytes'], 'used_bytes' => $global['used_bytes']]);
                $this->assertSame(1, DB::table('audit_events')->where('actor_id', $user->id)->where('event_type', 'storage.released')->count());
            }
            $this->assertSame('unrelated retained bytes', $disk->get($retained));
        } finally {
            foreach ($processes as $process) {
                $process->stop();
            }
            foreach ($streams as $stream) {
                $stream->close();
            }
            DB::table('storage_references')->where('owner_id', $user->id)->delete();
            DB::table('storage_reservations')->where('owner_id', $user->id)->delete();
            DB::table('storage_accounts')->where('scope', 'user')->where('subject_key', $user->getAuthIdentifier())->delete();
            DB::table('audit_events')->where('actor_id', $user->id)->delete();
            DB::table('profiles')->where('owner_id', $user->id)->delete();
            DB::table('users')->where('id', $user->id)->delete();
            DB::table('storage_accounts')->where('scope', 'global')->where('subject_key', 'core')->update($global);
            $disk->delete($row->temporaryKey());
            $disk->delete($retained);
        }
    }
}
