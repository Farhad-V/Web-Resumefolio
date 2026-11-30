<?php

namespace Tests\Feature;

use App\Models\StorageReservation;
use App\Models\User;
use App\Services\StorageCapacity;
use App\Services\StorageReservations;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Ramsey\Uuid\Uuid;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\Concerns\AuthenticatesAccounts;
use Tests\TestCase;

class StorageReconciliationTest extends TestCase
{
    use AuthenticatesAccounts, DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        app()->instance(StorageCapacity::class, new class extends StorageCapacity
        {
            public function snapshot(): array
            {
                return ['free' => 80 * 1024 ** 3, 'total' => 100 * 1024 ** 3];
            }
        });
    }

    private function ticket(User $user, bool $expired = true): StorageReservation
    {
        $row = app(StorageReservations::class)->reserve($user, $this->contextFor($user), (string) Uuid::uuid7(), 'text', 100);
        if ($expired) {
            $row->expires_at = now()->subHour();
            $row->save();
        }

        return $row;
    }

    private function reconcile(User $user, StorageReservation $row, bool $apply = true): array
    {
        return app(StorageReservations::class)->reconcile($user, $this->contextFor($user), (string) Uuid::fromBytes($row->id), $row->fresh()->version, $apply);
    }

    public function test_preview_is_read_only_and_expired_absent_ticket_releases_exactly_once(): void
    {
        $user = User::factory()->create();
        $row = $this->ticket($user);
        $this->assertSame('eligible', $this->reconcile($user, $row, false)['outcome']);
        $this->assertSame('reserved', $row->fresh()->state);
        $this->assertDatabaseHas('storage_accounts', ['scope' => 'global', 'reserved_bytes' => 100]);
        $this->assertSame('released', $this->reconcile($user, $row)['outcome']);
        $this->assertSame('released', $this->reconcile($user, $row)['outcome']);
        $this->assertDatabaseHas('storage_accounts', ['scope' => 'global', 'reserved_bytes' => 0, 'used_bytes' => 0]);
        $this->assertSame(1, DB::table('audit_events')->where('event_type', 'storage.released')->count());
    }

    public function test_live_ticket_completed_payload_and_unknown_payload_are_held(): void
    {
        $user = User::factory()->create();
        $live = $this->ticket($user, false);
        $this->assertSame('held_not_due', $this->reconcile($user, $live)['outcome']);
        $unknown = $this->ticket($user);
        Storage::disk('local')->put($unknown->temporaryKey(), 'unproven');
        $this->assertSame('held_unproven_payload', $this->reconcile($user, $unknown)['outcome']);
        $completed = $this->ticket($user);
        Storage::disk('local')->put($completed->temporaryKey(), 'completed');
        app(StorageReservations::class)->materialize($user, $this->contextFor($user), (string) Uuid::fromBytes($completed->id));
        $this->assertSame('held_completed', $this->reconcile($user, $completed)['outcome']);
        $this->assertSame('unproven', Storage::disk('local')->get($unknown->temporaryKey()));
        $this->assertSame('completed', Storage::disk('local')->get($completed->temporaryKey()));
        $this->assertDatabaseHas('storage_accounts', ['scope' => 'global', 'reserved_bytes' => 200, 'used_bytes' => 9]);
    }

    public function test_mutable_references_are_idempotent_and_last_detach_does_not_delete_bytes(): void
    {
        $user = User::factory()->create();
        $row = $this->ticket($user);
        Storage::disk('local')->put($row->temporaryKey(), 'retained');
        $service = app(StorageReservations::class);
        $id = (string) Uuid::fromBytes($row->id);
        $context = $this->contextFor($user);
        $service->materialize($user, $context, $id);
        $consumer = (string) Uuid::uuid7();
        $service->addReference($user, $context, $id, 'draft', $consumer);
        $version = $row->fresh()->version;
        $service->addReference($user, $context, $id, 'draft', $consumer);
        $this->assertSame($version, $row->fresh()->version);
        $this->assertDatabaseCount('storage_references', 1);
        $rendition = (string) Uuid::uuid7();
        $service->addReference($user, $context, $id, 'rendition', $rendition);
        $this->assertSame('held_reference', $this->reconcile($user, $row)['outcome']);
        $this->signedIn($user)->deleteJson('/account/storage-reservations/'.$id)->assertConflict();
        $service->removeReference($user, $context, $id, 'draft', $consumer);
        $this->assertSame('held_reference', $this->reconcile($user, $row)['outcome']);
        $service->removeReference($user, $context, $id, 'rendition', $rendition);
        $this->assertSame('finalized', $row->fresh()->state);
        $this->assertSame('held_completed', $this->reconcile($user, $row)['outcome']);
        $this->assertSame('retained', Storage::disk('local')->get($row->temporaryKey()));
        $this->assertDatabaseHas('storage_accounts', ['scope' => 'global', 'used_bytes' => 8]);
    }

    public function test_immutable_and_legacy_protection_cannot_be_removed_by_reconciliation(): void
    {
        $user = User::factory()->create();
        $service = app(StorageReservations::class);
        foreach (['publication', 'submission', 'legacy'] as $kind) {
            $row = $this->ticket($user);
            $id = (string) Uuid::fromBytes($row->id);
            $consumer = (string) Uuid::uuid7();
            if ($kind === 'legacy') {
                $service->protect($user, $this->contextFor($user), $id);
                $service->addReference($user, $this->contextFor($user), $id, 'draft', $consumer);
                $service->removeReference($user, $this->contextFor($user), $id, 'draft', $consumer);
                $this->assertTrue($row->fresh()->legacy_protected);
            } else {
                $service->addReference($user, $this->contextFor($user), $id, $kind, $consumer);
                try {
                    $service->removeReference($user, $this->contextFor($user), $id, $kind, $consumer);
                    $this->fail('Historical references cannot be removed.');
                } catch (HttpException $exception) {
                    $this->assertSame(409, $exception->getStatusCode());
                }
            }
            $this->assertSame('held_reference', $this->reconcile($user, $row)['outcome']);
        }
        $this->assertDatabaseHas('storage_accounts', ['scope' => 'global', 'reserved_bytes' => 300]);
    }

    public function test_audit_failure_before_intent_never_unlinks_and_after_unlink_is_retryable(): void
    {
        $user = User::factory()->create();
        $row = $this->ticket($user);
        Storage::disk('local')->put($row->temporaryKey(), 'payload');
        $id = (string) Uuid::fromBytes($row->id);
        $failEvent = 'storage.cleanup_requested';
        DB::listen(function ($query) use (&$failEvent) {
            if ($failEvent !== null && str_starts_with($query->sql, 'insert into `audit_events`') && in_array($failEvent, $query->bindings, true)) {
                throw new \RuntimeException('Synthetic persistence failure.');
            }
        });
        foreach (['storage.cleanup_requested', 'storage.released'] as $event) {
            $failEvent = $event;
            try {
                app(StorageReservations::class)->release($user, $this->contextFor($user), $id);
                $this->fail('Persistence failure must propagate.');
            } catch (\RuntimeException $exception) {
                $this->assertSame('Synthetic persistence failure.', $exception->getMessage());
            } finally {
                $failEvent = null;
            }
            if ($event === 'storage.cleanup_requested') {
                $this->assertSame('reserved', $row->fresh()->state);
                Storage::disk('local')->assertExists($row->temporaryKey());
            } else {
                $this->assertSame('uncertain', $row->fresh()->state);
                $this->assertTrue($row->fresh()->cleanup_requested);
                Storage::disk('local')->assertMissing($row->temporaryKey());
            }
            $this->assertDatabaseHas('storage_accounts', ['scope' => 'global', 'reserved_bytes' => 100, 'used_bytes' => 0]);
        }
        $this->assertSame('released', $this->reconcile($user, $row)['outcome']);
        $this->assertDatabaseHas('storage_accounts', ['scope' => 'global', 'reserved_bytes' => 0]);
        $this->assertSame(1, DB::table('audit_events')->where('event_type', 'storage.released')->count());
    }

    public function test_failed_delete_keeps_fence_and_blocks_late_reference_then_retry_succeeds(): void
    {
        $user = User::factory()->create();
        $row = $this->ticket($user);
        Storage::disk('local')->put($row->temporaryKey(), 'partial');
        $failure = new class extends StorageCapacity
        {
            public function removeTemporary(string $key): bool
            {
                return false;
            }
        };
        $id = (string) Uuid::fromBytes($row->id);
        try {
            (new StorageReservations($failure))->release($user, $this->contextFor($user), $id);
            $this->fail('Failed deletion must hold capacity.');
        } catch (HttpException $exception) {
            $this->assertSame(503, $exception->getStatusCode());
        }
        try {
            app(StorageReservations::class)->addReference($user, $this->contextFor($user), $id, 'draft', (string) Uuid::uuid7());
            $this->fail('Cleanup intent must fence new references.');
        } catch (HttpException $exception) {
            $this->assertSame(409, $exception->getStatusCode());
        }
        $this->assertDatabaseHas('storage_accounts', ['scope' => 'global', 'reserved_bytes' => 100]);
        $this->assertSame('released', $this->reconcile($user, $row)['outcome']);
        Storage::disk('local')->assertMissing($row->temporaryKey());
    }

    public function test_replaced_payload_and_symlink_are_held_and_partial_barrier_is_released(): void
    {
        $user = User::factory()->create();
        $row = $this->ticket($user);
        $disk = Storage::disk('local');
        $disk->put($row->temporaryKey(), 'ours');
        $row->payload_identity = app(StorageCapacity::class)->inspectTemporary($row->temporaryKey())['identity'];
        $row->save();
        // Keep the old inode alive so replacement cannot reuse it.
        rename($disk->path($row->temporaryKey()), $disk->path('old-payload'));
        $disk->put($row->temporaryKey(), 'replacement');
        $this->assertSame('held_unproven_payload', $this->reconcile($user, $row)['outcome']);
        $disk->delete($row->temporaryKey());
        symlink($disk->path('old-payload'), $disk->path($row->temporaryKey()));
        $this->assertSame('held_unobservable', $this->reconcile($user, $row)['outcome']);
        unlink($disk->path($row->temporaryKey()));
        $capacity = app(StorageCapacity::class);
        $writer = $capacity->acquireReceiver();
        try {
            $this->reconcile($user, $row);
            $this->fail('A live writer must block reconciliation.');
        } catch (HttpException $exception) {
            $this->assertSame(429, $exception->getStatusCode());
        } finally {
            fclose($writer);
        }
        $this->assertSame('released', $this->reconcile($user, $row)['outcome']);
        $this->assertSame('ours', $disk->get('old-payload'));
    }

    public function test_reconciliation_routes_enforce_owner_stale_version_and_input_allowlist(): void
    {
        $owner = User::factory()->create();
        $row = $this->ticket($owner);
        $url = '/account/storage-reservations/'.Uuid::fromBytes($row->id).'/reconciliation';
        $this->getJson($url)->assertUnauthorized();
        foreach ([User::factory()->create(), User::factory()->administrator()->create()] as $other) {
            $this->signedIn($other, $other->is_admin)->getJson($url)->assertNotFound();
            $this->postJson($url, ['version' => 1])->assertNotFound();
        }
        $this->signedIn($owner)->getJson($url.'?owner=override')->assertUnprocessable();
        $this->postJson($url, ['version' => 1, 'force' => true])->assertUnprocessable();
        $this->postJson($url, ['version' => 2])->assertConflict();
        $this->getJson($url)->assertOk()->assertJsonPath('outcome', 'eligible')->assertJsonMissingPath('reservation.payload_identity');
        $this->postJson($url, ['version' => 1])->assertOk()->assertJsonPath('outcome', 'released');
        $this->postJson($url, ['version' => 1])->assertOk()->assertJsonPath('outcome', 'released');
    }

    public function test_cross_owner_reference_is_rejected_by_database_constraint(): void
    {
        $owner = User::factory()->create();
        $other = User::factory()->create();
        $row = $this->ticket($owner);
        $this->expectException(QueryException::class);
        DB::table('storage_references')->insert(['reservation_id' => $row->id, 'owner_id' => $other->id,
            'consumer_type' => 'draft', 'consumer_id' => Uuid::uuid7()->getBytes(), 'created_at' => now()]);
    }

    public function test_cleanup_refuses_a_nested_caller_transaction_before_touching_payload(): void
    {
        $user = User::factory()->create();
        $row = $this->ticket($user);
        Storage::disk('local')->put($row->temporaryKey(), 'retained');
        try {
            DB::transaction(fn () => app(StorageReservations::class)->release($user, $this->contextFor($user), (string) Uuid::fromBytes($row->id)));
            $this->fail('A cleanup fence cannot be a caller savepoint.');
        } catch (HttpException $exception) {
            $this->assertSame(409, $exception->getStatusCode());
        }
        $this->assertSame('retained', Storage::disk('local')->get($row->temporaryKey()));
        $this->assertSame('reserved', $row->fresh()->state);
    }

    public function test_revoked_authority_and_failed_observation_cannot_free_capacity(): void
    {
        $user = User::factory()->create();
        $row = $this->ticket($user);
        $id = (string) Uuid::fromBytes($row->id);
        $context = $this->contextFor($user);
        $capacity = new class extends StorageCapacity
        {
            public function inspectTemporary(string $key): array
            {
                abort(503, 'Synthetic observation failure.');
            }
        };
        $this->assertSame('held_unobservable', (new StorageReservations($capacity))->reconcile($user, $context, $id, 1, true)['outcome']);
        DB::table('users')->where('id', $user->id)->update(['session_generation' => $user->session_generation + 1]);
        try {
            app(StorageReservations::class)->reconcile($user, $context, $id, 1, true);
            $this->fail('Revoked authority cannot reconcile.');
        } catch (HttpException $exception) {
            $this->assertSame(403, $exception->getStatusCode());
        }
        $this->assertSame('reserved', $row->fresh()->state);
        $this->assertDatabaseHas('storage_accounts', ['scope' => 'global', 'reserved_bytes' => 100]);
    }

    public function test_local_operator_defaults_to_preview_requires_review_and_refuses_other_targets(): void
    {
        $user = User::factory()->create();
        $row = $this->ticket($user);
        $arguments = ['owner' => $user->getAuthIdentifier(), 'reservation' => (string) Uuid::fromBytes($row->id), '--environment' => 'testing', '--database' => 'resumefolio_core_test'];
        $this->artisan('storage:reconcile', $arguments)->assertFailed();
        $this->artisan('storage:reconcile', [...$arguments, '--review' => 'I41-T03-test'])->assertSuccessful();
        $this->assertSame('reserved', $row->fresh()->state);
        $this->artisan('storage:reconcile', [...$arguments, '--review' => 'I41-T03-test', '--apply' => true])->assertFailed();
        DB::table('users')->where('id', $user->id)->update(['state' => 'disabled']);
        $this->artisan('storage:reconcile', [...$arguments, '--review' => 'I41-T03-test', '--apply' => true, '--expected-version' => '1'])->assertSuccessful();
        $this->assertSame('released', $row->fresh()->state);
        $this->assertDatabaseHas('audit_events', ['actor_id' => null, 'event_type' => 'storage.operator_review']);
        $this->assertDatabaseHas('audit_events', ['actor_id' => null, 'resource_id' => $user->id, 'event_type' => 'storage.released']);
        config(['database.connections.mysql.host' => 'other-host']);
        $this->artisan('storage:reconcile', [...$arguments, '--review' => 'I41-T03-test'])->assertFailed();
    }
}
