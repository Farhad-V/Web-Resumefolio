<?php

namespace Tests\Feature;

use App\Services\GitStorageLedger;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Ramsey\Uuid\Uuid;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

class GitStorageLedgerTest extends TestCase
{
    use DatabaseTransactions;

    private function repository(): string
    {
        $actor = Uuid::uuid7()->getBytes();
        $repository = Uuid::uuid7();
        DB::table('identity_actors')->insert(['id' => $actor, 'issuer' => 'https://core.invalid', 'core_subject' => (string) Uuid::uuid7(), 'active' => true]);
        DB::table('repositories')->insert(['id' => $repository->getBytes(), 'owner_id' => $actor, 'display_name' => 'Ledger test', 'storage_key' => (string) $repository, 'state' => 'active']);
        config(['git_storage.global_bytes' => 1000, 'git_storage.repository_bytes' => 600]);

        return (string) $repository;
    }

    private function denied(callable $action, int $status): void
    {
        try {
            $action();
            $this->fail('Invalid ledger transition admitted.');
        } catch (HttpException $e) {
            $this->assertSame($status, $e->getStatusCode());
        }
    }

    public function test_growth_is_reserved_and_measured_bytes_settle_exactly_once(): void
    {
        $repository = $this->repository();
        $ledger = app(GitStorageLedger::class);
        $operation = (string) Uuid::uuid7();
        $first = $ledger->reserve($operation, $repository, 100, 200);
        $this->assertTrue($first['created']);
        $this->assertFalse($ledger->reserve($operation, $repository, 100, 200)['created']);
        $this->assertSame(200, (int) DB::table('git_storage_global')->value('reserved_bytes'));
        $this->denied(fn () => $ledger->reserve($operation, $repository, 100, 201), 409);
        $row = $ledger->settle($operation, 1, 250, true);
        $this->assertSame('settled', $row['state']);
        $this->assertSame(250, (int) DB::table('git_storage_global')->value('used_bytes'));
        $this->assertSame(0, (int) DB::table('git_storage_global')->value('reserved_bytes'));
        $this->assertSame($row, $ledger->settle($operation, 1, 250, true));
        $this->assertSame([], $ledger->inspectRepository($repository)['pendingOperations']);
        $this->denied(fn () => $ledger->settle($operation, 2, 251, true), 409);
    }

    public function test_uncertain_work_remains_charged_until_confirmed_cleanup(): void
    {
        $repository = $this->repository();
        $ledger = app(GitStorageLedger::class);
        $operation = (string) Uuid::uuid7();
        $ledger->reserve($operation, $repository, 100, 200);
        $uncertain = $ledger->uncertain($operation, 1);
        $this->assertSame(2, $uncertain['version']);
        $this->travel(2)->days();
        try {
            $this->denied(fn () => $ledger->reserve((string) Uuid::uuid7(), $repository, 100, 100), 429);
            $this->denied(fn () => $ledger->settle($operation, 2, 120, false), 409);
            $this->denied(fn () => $ledger->settle($operation, 1, 120, true), 409);
            $this->assertSame(200, (int) DB::table('git_storage_global')->value('reserved_bytes'));
            $ledger->settle($operation, 2, 120, true);
            $this->assertSame(120, (int) DB::table('git_storage_global')->value('used_bytes'));
            $this->assertSame(0, (int) DB::table('git_storage_global')->value('reserved_bytes'));
        } finally {
            $this->travelBack();
        }
    }

    public function test_global_and_repository_limits_and_measurement_drift_deny_admission(): void
    {
        $first = $this->repository();
        $second = $this->repository();
        config(['git_storage.global_bytes' => 500]);
        $ledger = app(GitStorageLedger::class);
        $ledger->reserve((string) Uuid::uuid7(), $first, 100, 300);
        $this->denied(fn () => $ledger->reserve((string) Uuid::uuid7(), $second, 100, 100), 507);
        $this->denied(fn () => $ledger->reserve((string) Uuid::uuid7(), $second, 550, 100), 507);
        $this->assertSame(1, DB::table('git_storage_accounts')->count());
    }

    public function test_over_envelope_measurement_retains_charge_and_blocks_future_admission(): void
    {
        $repository = $this->repository();
        $ledger = app(GitStorageLedger::class);
        $operation = (string) Uuid::uuid7();
        $ledger->reserve($operation, $repository, 100, 50);
        $this->assertSame('uncertain', $ledger->settle($operation, 1, 151, true)['state']);
        $this->assertSame(50, (int) DB::table('git_storage_global')->value('reserved_bytes'));
        $this->assertTrue((bool) DB::table('git_storage_global')->value('blocked'));
        $this->denied(fn () => $ledger->reserve((string) Uuid::uuid7(), $repository, 100, 10), 503);
    }

    public function test_global_receive_slots_include_uncertain_work_and_release_after_cleanup(): void
    {
        $repositories = [$this->repository(), $this->repository(), $this->repository()];
        $ledger = app(GitStorageLedger::class);
        $operation = (string) Uuid::uuid7();
        $ledger->reserve($operation, $repositories[0], 0, 100);
        $ledger->reserve((string) Uuid::uuid7(), $repositories[1], 0, 100);
        $ledger->uncertain($operation, 1);
        $this->denied(fn () => $ledger->reserve((string) Uuid::uuid7(), $repositories[2], 0, 100), 429);
        $ledger->settle($operation, 2, 50, true);
        $ledger->reserve((string) Uuid::uuid7(), $repositories[2], 0, 100);
        $this->assertSame(200, (int) DB::table('git_storage_global')->value('reserved_bytes'));
        $this->denied(fn () => $ledger->reserve((string) Uuid::uuid7(), $repositories[0], 49, 100), 429);
    }

    public function test_changed_native_measurement_cannot_be_adopted_as_free_bytes(): void
    {
        $repository = $this->repository();
        $ledger = app(GitStorageLedger::class);
        $operation = (string) Uuid::uuid7();
        $ledger->reserve($operation, $repository, 100, 100);
        $ledger->settle($operation, 1, 150, true);
        $this->denied(fn () => $ledger->reserve((string) Uuid::uuid7(), $repository, 151, 100), 409);
        $this->assertSame(150, (int) DB::table('git_storage_global')->value('used_bytes'));
        $this->assertSame(0, (int) DB::table('git_storage_global')->value('reserved_bytes'));
    }

    public function test_recovery_inventory_is_scoped_read_only_and_available_during_a_capacity_trip(): void
    {
        $repository = $this->repository();
        $other = $this->repository();
        $ledger = app(GitStorageLedger::class);
        $operation = (string) Uuid::uuid7();
        $ledger->reserve($operation, $repository, 100, 50);
        $ledger->settle($operation, 1, 151, true);
        DB::table('repositories')->where('id', Uuid::fromString($repository)->getBytes())->update(['state' => 'archived']);
        $before = [DB::table('git_storage_global')->get()->all(), DB::table('git_storage_accounts')->get()->all(), DB::table('git_storage_operations')->get()->all()];
        $inventory = $ledger->inspectRepository($repository);
        $this->assertTrue($inventory['admissionBlocked']);
        $this->assertSame(100, $inventory['usedBytes']);
        $this->assertSame(50, $inventory['reservedBytes']);
        $this->assertSame([['operationId' => $operation, 'state' => 'uncertain', 'version' => 2,
            'beforeBytes' => 100, 'reservedBytes' => 50, 'afterBytes' => 151]], $inventory['pendingOperations']);
        $this->assertSame([], $ledger->inspectRepository($other)['pendingOperations']);
        $this->assertNull($ledger->inspectRepository($other)['usedBytes']);
        $this->assertEquals($before, [DB::table('git_storage_global')->get()->all(), DB::table('git_storage_accounts')->get()->all(), DB::table('git_storage_operations')->get()->all()]);
    }

    public function test_operator_inventory_refuses_implicit_mismatched_and_production_targets(): void
    {
        $repository = $this->repository();
        $this->artisan('git:inspect-reservations', ['repository' => $repository])->assertFailed();
        $this->artisan('git:inspect-reservations', ['repository' => $repository, '--environment' => 'testing', '--database' => 'other'])->assertFailed();
        config(['app.env' => 'production']);
        $this->artisan('git:inspect-reservations', ['repository' => $repository, '--environment' => 'production', '--database' => 'projectforge_dev'])->assertFailed();
    }
}
