<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\StorageCapacity;
use App\Services\StorageReservations;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Ramsey\Uuid\Uuid;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\Concerns\AuthenticatesAccounts;
use Tests\TestCase;

class StorageReservationTest extends TestCase
{
    use AuthenticatesAccounts, DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        $this->capacity(80 * 1024 ** 3, 100 * 1024 ** 3);
    }

    private function capacity(int $free, int $total, bool $cleanup = true): void
    {
        app()->instance(StorageCapacity::class, new class($free, $total, $cleanup) extends StorageCapacity
        {
            public function __construct(private int $free, private int $total, private bool $cleanup) {}

            public function snapshot(): array
            {
                return ['free' => $this->free, 'total' => $this->total];
            }

            public function removeTemporary(string $key): bool
            {
                return $this->cleanup && parent::removeTemporary($key);
            }
        });
    }

    private function request(int $bytes, string $category = 'text', ?string $operation = null): array
    {
        return ['bytes' => $bytes, 'category' => $category, 'operationId' => $operation ?? (string) Uuid::uuid7()];
    }

    public function test_file_boundaries_and_persisted_policy_are_enforced(): void
    {
        $user = User::factory()->create();
        $this->signedIn($user);
        foreach (['video' => 262144000, 'audio' => 52428800, 'pdf' => 15728640, 'image' => 10485760, 'text' => 2097152] as $category => $bytes) {
            $this->postJson('/account/storage-reservations', $this->request($bytes, $category))->assertOk()->assertJsonPath('reservation.bytes', $bytes);
            $this->postJson('/account/storage-reservations', $this->request($bytes + 1, $category))->assertUnprocessable();
        }
        $this->postJson('/account/storage-reservations', $this->request(0))->assertUnprocessable();
        $this->postJson('/account/storage-reservations', $this->request(-1))->assertUnprocessable();
        $this->postJson('/account/storage-reservations', $this->request(1, 'archive'))->assertUnprocessable();
        DB::table('storage_policies')->where('id', 1)->update(['file_bytes_json' => json_encode(['video' => 1, 'audio' => 1, 'pdf' => 1, 'image' => 1, 'text' => 1])]);
        $this->postJson('/account/storage-reservations', $this->request(2))->assertUnprocessable();
        $this->assertDatabaseCount('storage_reservations', 5);
    }

    public function test_user_and_global_limits_count_pending_bytes_and_deny_without_mutation(): void
    {
        DB::table('storage_policies')->where('id', 1)->update(['global_bytes' => 100, 'user_bytes' => 80]);
        $first = User::factory()->create();
        $second = User::factory()->create();
        $this->signedIn($first)->postJson('/account/storage-reservations', $this->request(60))->assertOk();
        $this->postJson('/account/storage-reservations', $this->request(21))->assertConflict();
        $this->signedIn($second)->postJson('/account/storage-reservations', $this->request(41))->assertConflict();
        $this->signedIn($first)->postJson('/account/storage-reservations', $this->request(20))->assertOk();
        $this->signedIn($second)->postJson('/account/storage-reservations', $this->request(20))->assertOk();
        $this->postJson('/account/storage-reservations', $this->request(1))->assertConflict();
        $this->assertDatabaseHas('storage_accounts', ['scope' => 'global', 'reserved_bytes' => 100, 'used_bytes' => 0]);
        $this->assertDatabaseHas('storage_accounts', ['subject_key' => $first->getAuthIdentifier(), 'reserved_bytes' => 80]);
        $this->assertDatabaseCount('storage_reservations', 3);
    }

    public function test_disk_reserve_uses_maximum_of_ten_gib_and_rounded_twenty_five_percent(): void
    {
        $this->signedIn(User::factory()->create());
        $this->capacity(10 * 1024 ** 3 + 100, 20 * 1024 ** 3);
        $this->postJson('/account/storage-reservations', $this->request(60))->assertOk();
        $this->postJson('/account/storage-reservations', $this->request(41))->assertConflict();
        $this->postJson('/account/storage-reservations', $this->request(40))->assertOk();
        // On a larger filesystem the 25% threshold dominates; all pending bytes count.
        $this->capacity(25 * 1024 ** 3 + 100, 100 * 1024 ** 3);
        $this->postJson('/account/storage-reservations', $this->request(1))->assertConflict();
        $this->capacity(25 * 1024 ** 3 + 101, 100 * 1024 ** 3 + 1);
        $this->postJson('/account/storage-reservations', $this->request(1))->assertConflict();
        $this->assertDatabaseHas('storage_accounts', ['scope' => 'global', 'reserved_bytes' => 100]);
    }

    public function test_operation_replay_is_idempotent_and_cannot_change_the_budget(): void
    {
        $user = User::factory()->create();
        $data = $this->request(60);
        $this->signedIn($user);
        $id = $this->postJson('/account/storage-reservations', $data)->assertOk()->json('reservation.id');
        $this->postJson('/account/storage-reservations', $data)->assertOk()->assertJsonPath('reservation.id', $id);
        $this->postJson('/account/storage-reservations', [...$data, 'bytes' => 61])->assertConflict();
        $this->postJson('/account/storage-reservations', [...$data, 'category' => 'pdf'])->assertConflict();
        $this->deleteJson('/account/storage-reservations/'.$id)->assertOk()->assertJsonPath('reservation.state', 'released');
        $this->deleteJson('/account/storage-reservations/'.$id)->assertOk();
        $this->postJson('/account/storage-reservations', $data)->assertOk()->assertJsonPath('reservation.state', 'released');
        $this->assertDatabaseHas('storage_accounts', ['scope' => 'global', 'reserved_bytes' => 0, 'used_bytes' => 0]);
        $this->assertDatabaseCount('storage_reservations', 1);
        $this->assertSame(1, DB::table('audit_events')->where('event_type', 'storage.released')->count());
    }

    public function test_materialized_quarantine_counts_once_and_cancel_removes_only_its_bytes(): void
    {
        $user = User::factory()->create();
        $service = app(StorageReservations::class);
        $context = $this->contextFor($user);
        $row = $service->reserve($user, $context, (string) Uuid::uuid7(), 'text', 100);
        $other = $service->reserve($user, $context, (string) Uuid::uuid7(), 'text', 20);
        Storage::disk('local')->put($row->temporaryKey(), str_repeat('x', 80));
        Storage::disk('local')->put($other->temporaryKey(), 'retained bytes');
        $id = (string) Uuid::fromBytes($row->id);
        $service->materialize($user, $context, $id);
        $service->materialize($user, $context, $id);
        $this->assertDatabaseHas('storage_accounts', ['scope' => 'global', 'reserved_bytes' => 20, 'used_bytes' => 80]);
        // Materialized bytes are already absent from physical free space, not subtracted twice.
        $this->capacity(10 * 1024 ** 3 + 30, 20 * 1024 ** 3);
        app(StorageReservations::class)->reserve($user, $context, (string) Uuid::uuid7(), 'text', 10);
        $service->release($user, $context, $id);
        Storage::disk('local')->assertMissing($row->temporaryKey());
        Storage::disk('local')->assertExists($other->temporaryKey());
        $this->assertDatabaseHas('storage_accounts', ['scope' => 'global', 'reserved_bytes' => 30, 'used_bytes' => 0]);
    }

    public function test_protected_expired_and_uncertain_work_never_frees_capacity_automatically(): void
    {
        $user = User::factory()->create();
        $service = app(StorageReservations::class);
        $context = $this->contextFor($user);
        $row = $service->reserve($user, $context, (string) Uuid::uuid7(), 'text', 60);
        $id = (string) Uuid::fromBytes($row->id);
        $service->protect($user, $context, $id);
        $this->signedIn($user)->deleteJson('/account/storage-reservations/'.$id)->assertConflict();
        $pending = $service->reserve($user, $context, (string) Uuid::uuid7(), 'text', 40);
        DB::table('storage_reservations')->where('id', $pending->id)->update(['expires_at' => now()->subDay()]);
        $this->assertDatabaseHas('storage_accounts', ['scope' => 'global', 'reserved_bytes' => 100]);
        $this->capacity(80 * 1024 ** 3, 100 * 1024 ** 3, false);
        Storage::disk('local')->put($pending->temporaryKey(), 'partial');
        $this->deleteJson('/account/storage-reservations/'.Uuid::fromBytes($pending->id))->assertStatus(503);
        $this->assertSame('uncertain', $pending->fresh()->state);
        $this->deleteJson('/account/storage-reservations/'.Uuid::fromBytes($pending->id))->assertConflict();
        $this->assertDatabaseHas('storage_accounts', ['scope' => 'global', 'reserved_bytes' => 100]);
    }

    public function test_owner_policy_current_admission_and_input_allowlist_apply_to_every_endpoint(): void
    {
        $owner = User::factory()->create();
        $this->postJson('/account/storage-reservations', $this->request(10))->assertUnauthorized();
        $this->signedIn($owner);
        $id = $this->postJson('/account/storage-reservations', $this->request(10))->assertOk()->json('reservation.id');
        $this->postJson('/account/storage-reservations', [...$this->request(10), 'owner_id' => 'someone-else'])->assertUnprocessable();
        $this->deleteJson('/account/storage-reservations/'.$id, ['state' => 'released'])->assertUnprocessable();
        foreach ([User::factory()->create(), User::factory()->administrator()->create()] as $other) {
            $this->signedIn($other, $other->is_admin)->getJson('/account/storage-reservations')->assertOk()->assertJsonCount(0, 'reservations');
            $this->deleteJson('/account/storage-reservations/'.$id)->assertNotFound();
        }
        $context = $this->contextFor($owner);
        DB::table('users')->where('id', $owner->id)->update(['session_generation' => 2]);
        try {
            app(StorageReservations::class)->reserve($owner, $context, (string) Uuid::uuid7(), 'text', 10);
            $this->fail('Stale authority cannot reserve capacity.');
        } catch (HttpException $exception) {
            $this->assertSame(403, $exception->getStatusCode());
        }
        $this->assertDatabaseCount('storage_reservations', 1);
    }

    public function test_oversized_or_missing_materialization_never_releases_held_capacity(): void
    {
        $user = User::factory()->create();
        $service = app(StorageReservations::class);
        $context = $this->contextFor($user);
        $row = $service->reserve($user, $context, (string) Uuid::uuid7(), 'text', 10);
        foreach ([null, str_repeat('x', 11)] as $content) {
            if ($content !== null) {
                Storage::disk('local')->put($row->temporaryKey(), $content);
            }
            try {
                $service->materialize($user, $context, (string) Uuid::fromBytes($row->id));
                $this->fail('Unproven/oversized bytes cannot finalize.');
            } catch (HttpException $exception) {
                $this->assertSame(409, $exception->getStatusCode());
            }
        }
        $this->assertDatabaseHas('storage_accounts', ['scope' => 'global', 'reserved_bytes' => 10, 'used_bytes' => 0]);
    }

    public function test_symlinked_ancestor_never_deletes_another_temporary_file(): void
    {
        $user = User::factory()->create();
        $row = app(StorageReservations::class)->reserve($user, $this->contextFor($user), (string) Uuid::uuid7(), 'text', 10);
        $disk = Storage::disk('local');
        $target = 'retained/'.Uuid::fromBytes($row->id).'/payload';
        $disk->put($target, 'keep');
        $this->assertTrue(symlink($disk->path('retained'), $disk->path('reservations')));
        $this->signedIn($user)->deleteJson('/account/storage-reservations/'.Uuid::fromBytes($row->id))->assertStatus(503);
        $this->assertSame('keep', $disk->get($target));
        $this->assertDatabaseHas('storage_accounts', ['scope' => 'global', 'reserved_bytes' => 10]);
        unlink($disk->path('reservations'));
    }

    public function test_invalid_policy_or_unavailable_capacity_fails_closed_without_a_ticket(): void
    {
        $user = User::factory()->create();
        $this->signedIn($user);
        $policy = DB::table('storage_policies')->where('id', 1)->value('file_bytes_json');
        DB::table('storage_policies')->where('id', 1)->update(['file_bytes_json' => '{}']);
        $this->postJson('/account/storage-reservations', $this->request(10))->assertStatus(503);
        DB::table('storage_policies')->where('id', 1)->update(['file_bytes_json' => $policy]);
        app()->instance(StorageCapacity::class, new class extends StorageCapacity
        {
            public function snapshot(): array
            {
                abort(503, 'Synthetic capacity observation failure.');
            }
        });
        $this->postJson('/account/storage-reservations', $this->request(10))->assertStatus(503);
        $this->assertDatabaseCount('storage_reservations', 0);
        $this->assertDatabaseCount('audit_events', 0);
        $this->assertDatabaseHas('storage_accounts', ['scope' => 'global', 'reserved_bytes' => 0, 'used_bytes' => 0]);
    }

    public function test_a_transaction_failure_rolls_back_ticket_counters_and_audit_together(): void
    {
        $user = User::factory()->create();
        $armed = true;
        DB::listen(function ($query) use (&$armed) {
            if ($armed && str_starts_with($query->sql, 'insert into `audit_events`')) {
                throw new \RuntimeException('Synthetic audit persistence failure.');
            }
        });
        try {
            app(StorageReservations::class)->reserve($user, $this->contextFor($user), (string) Uuid::uuid7(), 'text', 10);
            $this->fail('A persistence failure must not leave an admitted reservation.');
        } catch (\RuntimeException $exception) {
            $this->assertSame('Synthetic audit persistence failure.', $exception->getMessage());
        } finally {
            $armed = false;
        }
        $this->assertDatabaseCount('storage_reservations', 0);
        $this->assertDatabaseCount('audit_events', 0);
        $this->assertDatabaseHas('storage_accounts', ['scope' => 'global', 'reserved_bytes' => 0, 'used_bytes' => 0]);
    }
}
