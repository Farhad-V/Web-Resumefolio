<?php

namespace App\Services;

use App\Auth\SessionContext;
use App\Models\Artifact;
use App\Models\StorageReservation;
use App\Models\User;
use App\Support\DomainUuid;
use App\Support\IdentityAudit;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Ramsey\Uuid\Uuid;

trait RetiresArtifacts
{
    public function retireArtifact(User $actor, SessionContext $context, string $id, ?int $expectedVersion = null, bool $apply = false): array
    {
        if ($apply) {
            $this->cleanupBoundary();
        }
        // Processor slots -> receiving barrier -> SQL; parsers cannot race retirement.
        // Age never proves that a live worker has stopped writing.
        $held = [$this->capacity->acquireImageProcessor()];
        try {
            $held[] = $this->capacity->acquirePdfProcessor();
            $held[] = $this->capacity->acquireAvProcessor();
            array_push($held, ...$this->capacity->acquireReconciliationBarrier());
            $result = $this->locked($actor, $context, function ($global, $account, $user) use ($id, $expectedVersion, $apply) {
                $artifact = Artifact::query()->whereKey(DomainUuid::bytes($id))->where('owner_id', $user->id)->lockForUpdate()->firstOrFail();
                $receipt = DB::table('artifact_retirements')->where('artifact_id', $artifact->id)->where('owner_id', $user->id)->lockForUpdate()->first();
                abort_if($apply && $expectedVersion !== (int) ($receipt->requested_version ?? $artifact->version), 409, 'The file changed. Check retirement again.');
                if ($receipt && $artifact->state === 'deleted') {
                    return ['artifact' => $artifact->publicData(), 'outcome' => 'deleted', 'requestedVersion' => (int) $receipt->requested_version];
                }
                $attempt = DB::table('image_admissions')->where('artifact_id', $artifact->id)->where('owner_id', $user->id)->lockForUpdate()->first();
                $pdf = DB::table('pdf_admissions')->where('artifact_id', $artifact->id)->where('owner_id', $user->id)->lockForUpdate()->first();
                $av = DB::table('av_admissions')->where('artifact_id', $artifact->id)->where('owner_id', $user->id)->lockForUpdate()->first();
                $ids = array_values(array_unique(array_filter([$artifact->reservation_id, $attempt?->source_reservation_id, $attempt?->output_reservation_id])));
                $rows = StorageReservation::query()->where('owner_id', $user->id)->whereIn('id', $ids)->orderBy('id')->lockForUpdate()->get();
                abort_unless($rows->count() === count($ids), 409, 'File storage attribution is incomplete.');
                $outcome = $this->retirementEligibility($artifact, $rows);
                if ($receipt) {
                    abort_unless($artifact->state === 'deleting', 409);
                    if ($outcome === 'eligible') {
                        $outcome = 'cleanup_pending';
                    }
                } elseif (! in_array($artifact->state, ['usable', 'failed', 'quarantined'], true)
                    || ($artifact->state === 'quarantined' && $attempt?->state !== 'preparing' && $pdf?->state !== 'preparing' && $av?->state !== 'preparing')) {
                    $outcome = 'held_state';
                }
                if (! $apply) {
                    return ['artifact' => $artifact->publicData(), 'outcome' => $outcome,
                        'requestedVersion' => (int) ($receipt->requested_version ?? $artifact->version), 'copies' => $rows->where('state', '!=', 'released')->count()];
                }
                abort_unless(in_array($outcome, ['eligible', 'cleanup_pending'], true), 409, 'This file is retained by a reference or unavailable state. Remove eligible draft selections first; historical and uncertain references remain protected.');
                if (! $receipt) {
                    abort_if($artifact->version > 9007199254740989, 409);
                    DB::table('artifact_retirements')->insert(['artifact_id' => $artifact->id, 'owner_id' => $user->id,
                        'requested_version' => $artifact->version, 'created_at' => now(), 'updated_at' => now()]);
                    $artifact->forceFill(['state' => 'deleting', 'version' => $artifact->version + 1])->save();
                    if ($attempt?->state === 'preparing') {
                        DB::table('image_admissions')->where('id', $attempt->id)->update(['state' => 'failed', 'worker_token_hash' => null, 'updated_at' => now()]);
                    }
                    if ($pdf?->state === 'preparing') {
                        DB::table('pdf_admissions')->where('artifact_id', $artifact->id)->update(['state' => 'failed', 'worker_token_hash' => null, 'updated_at' => now()]);
                    }
                    foreach ($rows as $row) {
                        if ($av?->state === 'preparing') {
                            DB::table('av_admissions')->where('artifact_id', $artifact->id)->update(['state' => 'failed', 'worker_token_hash' => null, 'updated_at' => now()]);
                        }
                        if ($row->state === 'released') {
                            continue;
                        }
                        DB::table('storage_references')->where('reservation_id', $row->id)->where('owner_id', $user->id)
                            ->where('consumer_type', 'artifact')->where('consumer_id', $artifact->id)->delete();
                        // Only the validated artifact reference can relinquish protection.
                        // This transition and cleanup intent commit together, before unlink.
                        if ($row->state === 'protected') {
                            $row->state = $row->materialized_bytes > 0 ? 'finalized' : 'reserved';
                        }
                        $this->cleanupIntent($row, $user, (string) Uuid::fromBytes($row->id), false);
                    }
                    IdentityAudit::record('storage.artifact_retirement_requested', $user, null, ['artifact_id' => $id]);
                }

                return ['reservationIds' => $rows->map(fn ($row) => (string) Uuid::fromBytes($row->id))->all()];
            });
            if (! isset($result['reservationIds'])) {
                return $result;
            }
            // Each unlink/refund uses the existing confirmed-cleanup transaction.
            foreach ($result['reservationIds'] as $reservationId) {
                $this->completeCleanup($actor, $context, $reservationId);
            }

            return $this->locked($actor, $context, function ($global, $account, $user) use ($id, $result) {
                $artifact = Artifact::query()->whereKey(DomainUuid::bytes($id))->where('owner_id', $user->id)->lockForUpdate()->firstOrFail();
                $pending = StorageReservation::query()->where('owner_id', $user->id)->whereIn('id', array_map(fn ($value) => DomainUuid::bytes($value), $result['reservationIds']))->where('state', '!=', 'released')->exists();
                if (! $pending && $artifact->state === 'deleting') {
                    $artifact->forceFill(['state' => 'deleted', 'version' => $artifact->version + 1])->save();
                    DB::table('artifact_retirements')->where('artifact_id', $artifact->id)->where('owner_id', $user->id)->update(['completed_at' => now(), 'updated_at' => now()]);
                    IdentityAudit::record('storage.artifact_retired', $user, null, ['artifact_id' => $id]);
                }
                $receipt = DB::table('artifact_retirements')->where('artifact_id', $artifact->id)->sole();

                return ['artifact' => $artifact->publicData(), 'outcome' => $pending ? 'cleanup_pending' : 'deleted', 'requestedVersion' => (int) $receipt->requested_version];
            });
        } finally {
            foreach ($held as $file) {
                fclose($file);
            }
        }
    }

    private function retirementEligibility(Artifact $artifact, Collection $rows): string
    {
        // Check the actual consumer association as well as storage projections.
        if (DB::table('resume_artifacts')->where('artifact_id', $artifact->id)->exists()
            || DB::table('generated_draft_pdfs')->where('artifact_id', $artifact->id)->exists()
            || DB::table('uploaded_draft_pdfs')->where('artifact_id', $artifact->id)->exists()
            || DB::table('generated_publication_pdfs')->where('artifact_id', $artifact->id)->exists()
            || DB::table('publication_artifacts')->where('artifact_id', $artifact->id)->exists()
            || app(SubmittedMaterialProtection::class)->held('artifact_id', $artifact->id)) {
            return 'held_reference';
        }
        foreach ($rows as $row) {
            $references = DB::table('storage_references')->where('reservation_id', $row->id);
            $own = (clone $references)->where('owner_id', $artifact->owner_id)->where('consumer_type', 'artifact')->where('consumer_id', $artifact->id)->exists();
            $other = (clone $references)->where(fn ($query) => $query->where('owner_id', '!=', $artifact->owner_id)->orWhere('consumer_type', '!=', 'artifact')->orWhere('consumer_id', '!=', $artifact->id))->exists();
            if ($row->legacy_protected || $other || ($row->state === 'protected' && ! $own)) {
                return 'held_reference';
            }
        }

        return 'eligible';
    }
}
