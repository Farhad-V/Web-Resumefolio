<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Ramsey\Uuid\Uuid;
use Symfony\Component\Process\InputStream;
use Symfony\Component\Process\Process;
use Tests\Concerns\AuthenticatesAccounts;
use Tests\TestCase;

class StorageConcurrencyTest extends TestCase
{
    use AuthenticatesAccounts;

    public function test_two_owners_cannot_over_reserve_global_capacity(): void
    {
        $this->exercise(false);
    }

    public function test_competing_same_operation_counts_once_and_returns_the_same_identity(): void
    {
        $this->exercise(true);
    }

    public function test_competing_distinct_operations_cannot_over_reserve_one_user(): void
    {
        $this->exercise(false, true);
    }

    private function exercise(bool $sameOperation, bool $sameOwner = false): void
    {
        $this->assertSame('resumefolio_core_test', DB::selectOne('SELECT DATABASE() AS name')->name);
        $policy = (array) DB::table('storage_policies')->where('id', 1)->sole();
        $global = (array) DB::table('storage_accounts')->where('scope', 'global')->where('subject_key', 'core')->sole();
        $this->assertSame(0, $global['used_bytes']);
        $this->assertSame(0, $global['reserved_bytes']);
        $users = [User::factory()->create(), User::factory()->create()];
        try {
            DB::table('storage_policies')->where('id', 1)->update(['global_bytes' => $sameOwner ? 1000 : 100, 'user_bytes' => 100]);
            $operation = (string) Uuid::uuid7();
            $inputs = array_map(fn ($user) => ['userId' => $user->getAuthIdentifier(), 'operation' => (string) Uuid::uuid7(),
                'context' => [(int) $user->session_generation, hash('sha256', $user->password_hash), '', now()->timestamp, now()->timestamp, now()->timestamp]], $users);
            if ($sameOperation) {
                $inputs = [[...$inputs[0], 'operation' => $operation], [...$inputs[0], 'operation' => $operation]];
            } elseif ($sameOwner) {
                $inputs[1] = [...$inputs[0], 'operation' => (string) Uuid::uuid7()];
            }
            $results = $this->race($inputs);
            if ($sameOperation) {
                $this->assertStringStartsWith('accepted:', $results[0]);
                $this->assertSame($results[0], $results[1]);
            } else {
                $this->assertStringStartsWith('accepted:', $results[0]);
                $this->assertSame('conflict', $results[1]);
            }
            $this->assertDatabaseHas('storage_accounts', ['scope' => 'global', 'reserved_bytes' => 60, 'used_bytes' => 0]);
            $this->assertSame(1, DB::table('storage_reservations')->whereIn('owner_id', array_map(fn ($user) => $user->id, $users))->count());
            $this->assertSame(1, DB::table('audit_events')->whereIn('actor_id', array_map(fn ($user) => $user->id, $users))->where('event_type', 'storage.reserved')->count());
        } finally {
            foreach ($users as $user) {
                DB::table('storage_reservations')->where('owner_id', $user->id)->delete();
                DB::table('storage_accounts')->where('scope', 'user')->where('subject_key', $user->getAuthIdentifier())->delete();
                DB::table('audit_events')->where('actor_id', $user->id)->delete();
                DB::table('profiles')->where('owner_id', $user->id)->delete();
                DB::table('users')->where('id', $user->id)->delete();
            }
            DB::table('storage_accounts')->where('scope', 'global')->where('subject_key', 'core')->update($global);
            DB::table('storage_policies')->where('id', 1)->update($policy);
        }
    }

    private function race(array $inputs): array
    {
        $processes = [];
        $streams = [];
        try {
            foreach ($inputs as $input) {
                $stream = new InputStream;
                $process = new Process([PHP_BINARY, base_path('tests/Support/storage-race.php')], base_path(), null, $stream, 20);
                $process->start();
                $stream->write(json_encode($input, JSON_THROW_ON_ERROR)."\n");
                $processes[] = $process;
                $streams[] = $stream;
            }
            foreach ($processes as $process) {
                $this->assertTrue($process->waitUntil(fn ($type, $output) => str_contains($output, 'ready')));
            }
            foreach ($streams as $stream) {
                $stream->write("go\n");
                $stream->close();
            }
            $results = [];
            foreach ($processes as $process) {
                $this->assertSame(0, $process->wait(), $process->getErrorOutput());
                $results[] = trim(str_replace('ready', '', $process->getOutput()));
            }
            sort($results);

            return $results;
        } finally {
            foreach ($processes as $process) {
                $process->stop();
            }
        }
    }
}
