<?php

namespace App\Services;

use App\Auth\SessionContext;
use App\Models\StorageReservation;
use App\Models\User;
use App\Support\DomainUuid;
use App\Support\IdentityAudit;
use Illuminate\Support\Facades\DB;
use Ramsey\Uuid\Uuid;
use Throwable;

/** Shared ledger locking protocol; no public reference-management endpoint. */
trait ReconcilesStorage
{
    private function cleanupBoundary(): void
    {
        // A caller-owned transaction would turn the committed intent into a
        // savepoint and reintroduce the unlink/rollback window. Unit fixtures
        // alone may wrap one transaction; crash tests use real commits.
        $fixture = app()->runningUnitTests() ? 1 : 0;
        abort_if(DB::transactionLevel() > $fixture, 409, 'Cleanup requires an independent transaction boundary.');
    }

    private function referenced(StorageReservation $row): bool
    {
        return $row->legacy_protected || $row->state === 'protected'
            || app(SubmittedMaterialProtection::class)->held('reservation_id', $row->id)
            || DB::table('storage_references')->where('reservation_id', $row->id)->exists();
    }

    // Trusted consumer modules must create their consumer and this reference in
    // one database transaction. A UUID alone does not establish a real consumer.
    public function addReference(User $actor, SessionContext $context, string $id, string $kind, string $consumer): StorageReservation
    {
        abort_unless(in_array($kind, ['draft', 'publication', 'submission', 'rendition'], true), 422);
        $consumerId = DomainUuid::bytes($consumer);

        return $this->locked($actor, $context, function ($global, $account, $user) use ($id, $kind, $consumerId) {
            $row = $this->owned($user, $id);
            abort_unless(in_array($row->state, ['reserved', 'finalized', 'protected'], true) && ! $row->cleanup_requested, 409);
            $references = DB::table('storage_references')->where('reservation_id', $row->id);
            if ((clone $references)->where('consumer_type', $kind)->where('consumer_id', $consumerId)->exists()) {
                return $row;
            }
            // Preserve a protected row written by an older application revision.
            if ($row->state === 'protected' && ! $references->exists()) {
                $row->legacy_protected = true;
            }
            DB::table('storage_references')->insert(['reservation_id' => $row->id, 'owner_id' => $user->id,
                'consumer_type' => $kind, 'consumer_id' => $consumerId, 'created_at' => now()]);
            $this->saveState($row, 'protected', $row->materialized_bytes);
            IdentityAudit::record('storage.reference_added', $user, null, ['reservation_id' => $id, 'kind' => $kind]);

            return $row;
        });
    }

    public function removeReference(User $actor, SessionContext $context, string $id, string $kind, string $consumer): StorageReservation
    {
        // Historical publication/submission bytes require a later retention policy.
        abort_unless(in_array($kind, ['draft', 'rendition'], true), 409);
        $consumerId = DomainUuid::bytes($consumer);

        return $this->locked($actor, $context, function ($global, $account, $user) use ($id, $kind, $consumerId) {
            $row = $this->owned($user, $id);
            $deleted = DB::table('storage_references')->where('reservation_id', $row->id)->where('consumer_type', $kind)->where('consumer_id', $consumerId)->delete();
            if ($deleted) {
                $remaining = DB::table('storage_references')->where('reservation_id', $row->id)->exists();
                $this->saveState($row, $row->legacy_protected || $remaining ? 'protected' : ($row->materialized_bytes > 0 ? 'finalized' : 'reserved'), $row->materialized_bytes);
                IdentityAudit::record('storage.reference_removed', $user, null, ['reservation_id' => $id, 'kind' => $kind]);
            }

            return $row;
        });
    }

    /** @return array{reservation: array, outcome: string} */
    public function reconcile(User $actor, ?SessionContext $context, string $id, ?int $expectedVersion = null, bool $apply = false, ?string $operatorReview = null): array
    {
        if ($apply) {
            $this->cleanupBoundary();
        }
        // Kernel ownership, never elapsed lease time, excludes active writers.
        $held = $this->capacity->acquireReconciliationBarrier();
        try {
            $result = $this->locked($actor, $context, function ($global, $account, $user) use ($id, $expectedVersion, $apply, $operatorReview) {
                $row = $this->owned($user, $id);
                if ($row->state === 'released') {
                    return ['reservation' => $row->publicData(), 'outcome' => 'released'];
                }
                abort_if($apply && $expectedVersion !== $row->version, 409, 'Reservation changed; preview again.');
                $outcome = $this->cleanupEligibility($row);
                if ($apply && $outcome === 'eligible') {
                    $row = $this->cleanupIntent($row, $user, $id, false, $operatorReview);
                }

                return ['reservation' => $row->publicData(), 'outcome' => $outcome];
            });
            if ($apply && $result['outcome'] === 'eligible') {
                $row = $this->completeCleanup($actor, $context, $id, $operatorReview);

                return ['reservation' => $row->publicData(), 'outcome' => $row->state === 'released' ? 'released' : 'held_cleanup_uncertain'];
            }

            return $result;
        } finally {
            foreach ($held as $file) {
                fclose($file);
            }
        }
    }

    private function cleanupEligibility(StorageReservation $row): string
    {
        if ($this->referenced($row)) {
            return 'held_reference';
        }
        if ($row->state === 'finalized' && ! $row->cleanup_requested) {
            return 'held_completed';
        }
        if (in_array($row->state, ['reserved', 'receiving'], true) && $row->expires_at->isFuture()) {
            return 'held_not_due';
        }
        try {
            $payload = $this->capacity->inspectTemporary($row->temporaryKey());
            if ($payload['exists'] && (! is_string($row->payload_identity) || ! hash_equals($row->payload_identity, $payload['identity']))) {
                return 'held_unproven_payload';
            }
        } catch (Throwable) {
            return 'held_unobservable';
        }

        return 'eligible';
    }

    // This transaction must commit before any unlink. If a later SQL transaction
    // rolls back after unlink, this durable fence remains charged and retryable.
    private function cleanupIntent(StorageReservation $row, User $user, string $id, bool $claim, ?string $operatorReview = null): StorageReservation
    {
        abort_if($this->referenced($row), 409);
        if ($claim && $row->payload_identity === null) {
            try {
                $row->payload_identity = $this->capacity->inspectTemporary($row->temporaryKey())['identity'];
            } catch (Throwable) {
                // Observation failure is held; never treat it as absence.
            }
        }
        $row->receive_token_hash = null;
        $row->cleanup_requested = true;
        $this->saveState($row, 'uncertain', $row->materialized_bytes);
        $this->cleanupAudit('storage.cleanup_requested', $user, $id, $operatorReview);

        return $row;
    }

    private function completeCleanup(User $actor, ?SessionContext $context, string $id, ?string $operatorReview = null): StorageReservation
    {
        return $this->locked($actor, $context, function ($global, $account, $user) use ($id, $operatorReview) {
            $row = $this->owned($user, $id);
            if ($row->state === 'released') {
                return $row;
            }
            abort_unless($row->state === 'uncertain' && $row->cleanup_requested && ! $this->referenced($row), 409);
            try {
                $payload = $this->capacity->inspectTemporary($row->temporaryKey());
                if ($payload['exists']) {
                    if (! is_string($row->payload_identity) || ! hash_equals($row->payload_identity, $payload['identity'])
                        || ! $this->capacity->removeTemporary($row->temporaryKey())) {
                        return $row;
                    }
                }
                if ($this->capacity->inspectTemporary($row->temporaryKey())['exists']) {
                    return $row;
                }
            } catch (Throwable) {
                return $row;
            }
            $this->adjust($global, $account, $row->materialized_bytes > 0 ? 0 : -$row->bytes, -$row->materialized_bytes);
            $this->saveState($row, 'released', $row->materialized_bytes);
            $this->cleanupAudit('storage.released', $user, $id, $operatorReview);

            return $row;
        });
    }

    private function cleanupAudit(string $event, User $user, string $id, ?string $operatorReview): void
    {
        if ($operatorReview === null) {
            IdentityAudit::record($event, $user, null, ['reservation_id' => $id]);

            return;
        }
        DB::table('audit_events')->insert(['id' => Uuid::uuid7()->getBytes(), 'actor_id' => null,
            'resource_id' => $user->id, 'event_type' => $event, 'outcome' => 'accepted',
            'metadata_json' => json_encode(['reservation_id' => $id, 'review' => $operatorReview], JSON_THROW_ON_ERROR),
            'occurred_at' => now()->format('Y-m-d H:i:s.u')]);
    }
}
