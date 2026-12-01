<?php

namespace Tests\Feature;

use App\Services\GitStorageLedger;
use Illuminate\Support\Facades\DB;
use Ramsey\Uuid\Uuid;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Symfony\Component\Process\InputStream;
use Symfony\Component\Process\Process;
use Tests\TestCase;

class GitStorageConcurrencyTest extends TestCase
{
    public function test_competing_repositories_cannot_over_reserve_global_capacity(): void
    {
        $this->exercise('global');
    }

    public function test_one_repository_cannot_run_two_distinct_receives(): void
    {
        $this->exercise('repository');
    }

    public function test_repeated_operation_books_one_reservation(): void
    {
        $this->exercise('same');
    }

    public function test_killed_broker_reservation_is_discoverable_after_reconnection_without_its_journal(): void
    {
        $this->exercise('crash');
    }

    private function exercise(string $mode): void
    {
        $this->assertSame('projectforge_test', DB::selectOne('SELECT DATABASE() AS name')->name);
        $original = (array) DB::table('git_storage_global')->where('id', 1)->sole();
        $this->assertSame(0, (int) $original['reserved_bytes']);
        $actor = Uuid::uuid7()->getBytes();
        $repos = [Uuid::uuid7(), Uuid::uuid7()];
        $processes = [];
        $streams = [];
        DB::table('identity_actors')->insert(['id' => $actor, 'issuer' => 'https://core.invalid', 'core_subject' => (string) Uuid::uuid7(), 'active' => true]);
        try {
            foreach ($repos as $repo) {
                DB::table('repositories')->insert(['id' => $repo->getBytes(), 'owner_id' => $actor, 'display_name' => 'SQL race', 'storage_key' => (string) $repo, 'state' => 'active']);
            }
            $operation = (string) Uuid::uuid7();
            for ($index = 0; $index < ($mode === 'crash' ? 1 : 2); $index++) {
                $stream = new InputStream;
                $process = new Process([PHP_BINARY, base_path('tests/Support/git-ledger-worker.php')], base_path(), null, $stream, 15);
                $process->start();
                $streams[] = $stream;
                $processes[] = $process;
                $stream->write(json_encode(['repository' => (string) $repos[$mode === 'global' ? $index : 0], 'operation' => $mode === 'same' ? $operation : (string) Uuid::uuid7(), 'hold' => $mode === 'crash'])."\n");
                $this->assertTrue($process->waitUntil(fn ($type, $output) => str_contains($output, 'ready')));
            }
            foreach ($streams as $stream) {
                $stream->write("go\n");
                if ($mode !== 'crash') {
                    $stream->close();
                }
            }
            if ($mode === 'crash') {
                $process = $processes[0];
                $this->assertTrue($process->waitUntil(fn ($type, $output) => str_contains($output, 'committed')));
                $process->signal(9);
                $process->wait();
                $this->assertTrue($process->hasBeenSignaled());
                $this->assertSame(9, $process->getTermSignal());
                DB::disconnect();
                $inventory = app(GitStorageLedger::class)->inspectRepository((string) $repos[0]);
                $this->assertSame(100, $inventory['reservedBytes']);
                $this->assertSame(0, $inventory['usedBytes']);
                $this->assertCount(1, $inventory['pendingOperations']);
                $this->assertSame('reserved', $inventory['pendingOperations'][0]['state']);
                $this->assertSame(1, $inventory['pendingOperations'][0]['version']);
                $this->assertSame([], app(GitStorageLedger::class)->inspectRepository((string) $repos[1])['pendingOperations']);
                $this->artisan('git:inspect-reservations', ['repository' => (string) $repos[0], '--environment' => 'testing', '--database' => 'projectforge_test'])
                    ->expectsOutput(json_encode($inventory, JSON_THROW_ON_ERROR))->assertSuccessful();
                try {
                    app(GitStorageLedger::class)->reserve((string) Uuid::uuid7(), (string) $repos[0], 0, 100);
                    $this->fail('Process death must not release receive ownership.');
                } catch (HttpException $error) {
                    $this->assertSame(429, $error->getStatusCode());
                }
                $this->assertSame(100, (int) DB::table('git_storage_global')->value('reserved_bytes'));

                return;
            }
            $results = [];
            foreach ($processes as $process) {
                $this->assertSame(0, $process->wait());
                $results[] = json_decode(trim(str_replace("ready\n", '', $process->getOutput())), true, flags: JSON_THROW_ON_ERROR);
            }
            $statuses = array_column($results, 'status');
            sort($statuses);
            $this->assertSame($mode === 'same' ? [200, 200] : [200, $mode === 'global' ? 507 : 429], $statuses);
            if ($mode === 'same') {
                $created = array_column($results, 'created');
                sort($created);
                $this->assertSame([false, true], $created);
            }
            $this->assertSame(100, (int) DB::table('git_storage_global')->value('reserved_bytes'));
            $this->assertSame(1, DB::table('git_storage_operations')->whereIn('repository_id', array_map(fn ($r) => $r->getBytes(), $repos))->count());
        } finally {
            foreach ($processes as $process) {
                $process->stop();
            }
            $ids = array_map(fn ($repo) => $repo->getBytes(), $repos);
            DB::table('git_storage_operations')->whereIn('repository_id', $ids)->delete();
            DB::table('git_storage_accounts')->whereIn('repository_id', $ids)->delete();
            DB::table('repositories')->whereIn('id', $ids)->delete();
            DB::table('identity_actors')->where('id', $actor)->delete();
            DB::table('git_storage_global')->where('id', 1)->update($original);
        }
    }
}
