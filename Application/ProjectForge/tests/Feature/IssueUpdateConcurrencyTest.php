<?php

namespace Tests\Feature;

use App\Models\IdentityActor;
use Illuminate\Support\Facades\DB;
use Ramsey\Uuid\Uuid;
use Symfony\Component\Process\Process;
use Tests\TestCase;

class IssueUpdateConcurrencyTest extends TestCase
{
    public function test_overlapping_same_key_updates_replay_one_result(): void
    {
        $this->race(true);
    }

    public function test_overlapping_distinct_keys_cannot_overwrite_a_newer_version(): void
    {
        $this->race(false);
    }

    private function race(bool $sameKey): void
    {
        $this->assertTrue(app()->environment('testing'));
        $this->assertSame('projectforge_test', DB::selectOne('SELECT DATABASE() AS name')->name);
        $actor = new IdentityActor;
        $actor->id = Uuid::uuid7()->getBytes();
        $actor->issuer = 'https://concurrency.invalid';
        $actor->core_subject = (string) Uuid::uuid7();
        $actor->active = true;
        $actor->save();
        $repository = Uuid::uuid7();
        $issue = Uuid::uuid7();
        $processes = [];
        try {
            DB::table('repositories')->insert(['id' => $repository->getBytes(), 'owner_id' => $actor->id,
                'display_name' => 'Synthetic concurrent update', 'storage_key' => 'issue-update-test-'.$repository,
                'state' => 'active', 'next_issue_no' => 2, 'created_at' => now(), 'updated_at' => now()]);
            DB::table('repository_grants')->insert(['repository_id' => $repository->getBytes(), 'user_id' => $actor->id, 'role' => 'writer']);
            DB::table('issues')->insert(['id' => $issue->getBytes(), 'repository_id' => $repository->getBytes(),
                'issue_no' => 1, 'title' => 'Synthetic', 'body' => '', 'state' => 'todo', 'priority' => 'normal',
                'version' => 1, 'created_at' => now(), 'updated_at' => now()]);
            DB::beginTransaction();
            DB::table('repositories')->where('id', $repository->getBytes())->lockForUpdate()->sole();
            for ($i = 0; $i < 2; $i++) {
                $process = new Process([PHP_BINARY, base_path('tests/Support/issue-update-worker.php')], base_path());
                $process->setTimeout(25)->setInput(json_encode([
                    'actor' => (string) Uuid::fromBytes($actor->id), 'repository' => (string) $repository,
                    'issue' => (string) $issue, 'key' => $sameKey ? 'shared-key' : 'distinct-key-'.$i,
                ], JSON_THROW_ON_ERROR));
                $process->start();
                $processes[] = $process;
            }
            foreach ($processes as $process) {
                $this->assertTrue($process->waitUntil(fn ($type, $buffer) => str_contains($buffer, "ready\n")));
                $this->assertTrue($process->isRunning());
            }
            DB::commit();
            $results = [];
            foreach ($processes as $process) {
                $this->assertSame(0, $process->wait(), $process->getErrorOutput());
                $results[] = json_decode(substr($process->getOutput(), strlen("ready\n")), true, flags: JSON_THROW_ON_ERROR);
            }
            if ($sameKey) {
                $this->assertSame($results[0], $results[1]);
                $this->assertSame(200, $results[0]['status']);
            } else {
                $statuses = array_column($results, 'status');
                sort($statuses);
                $this->assertSame([200, 409], $statuses);
                $failed = $results[0]['status'] === 409 ? $results[0] : $results[1];
                $this->assertSame('version_conflict', $failed['code']);
            }
            $this->assertSame(2, (int) DB::table('issues')->where('id', $issue->getBytes())->value('version'));
            $this->assertSame(1, DB::table('issue_events')->where('issue_id', $issue->getBytes())->count());
            $this->assertSame(1, DB::table('idempotency_records')->where('actor_id', $actor->id)->count());
        } finally {
            if (DB::transactionLevel() > 0) {
                DB::rollBack();
            }
            foreach ($processes as $process) {
                if ($process->isRunning()) {
                    $process->stop();
                }
            }
            DB::table('idempotency_records')->where('actor_id', $actor->id)->delete();
            DB::table('issue_events')->where('repository_id', $repository->getBytes())->delete();
            DB::table('issues')->where('repository_id', $repository->getBytes())->delete();
            DB::table('repository_grants')->where('repository_id', $repository->getBytes())->delete();
            DB::table('repositories')->where('id', $repository->getBytes())->delete();
            DB::table('identity_actors')->where('id', $actor->id)->delete();
        }
    }
}
