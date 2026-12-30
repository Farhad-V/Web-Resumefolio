<?php

namespace App\Services;

use App\Auth\SessionContext;
use App\Models\Artifact;
use App\Models\StorageReservation;
use App\Models\User;
use App\Support\DomainUuid;
use App\Support\IdentityAudit;
use Closure;
use Illuminate\Support\Facades\DB;
use Ramsey\Uuid\Uuid;
use stdClass;

class StorageReservations
{
    use AdmitsAv;
    use AdmitsImages;
    use AdmitsPdfs;
    use CapturesSubmittedMaterials;
    use GeneratesDraftPdfs;
    use GeneratesPublicationPdfs;
    use ManagesApplications;
    use RebindsArtifactDevice;
    use ReconcilesPublicationPdfs;
    use ReconcilesStorage;
    use RecoversArtifactCopies;
    use RetiresArtifacts;

    public function __construct(private StorageCapacity $capacity) {}

    /** Internal bounded text consumer: validation and its durable reference commit together. */
    public function admitText(User $actor, SessionContext $context, string $id, int $version, string $name, ?string $locale): array
    {
        return $this->locked($actor, $context, function ($global, $account, $user) use ($id, $version, $name, $locale) {
            $row = $this->owned($user, $id);
            $existing = Artifact::query()->where('reservation_id', $row->id)->where('owner_id', $user->id)->lockForUpdate()->first();
            if ($existing) {
                abort_unless($existing->name === $name && $existing->locale === $locale && (int) $existing->reservation_version === $version, 409, 'This upload already has different admission inputs.');

                return ['artifact' => $existing->publicData(), 'created' => false];
            }
            abort_unless($row->state === 'finalized' && ! $row->cleanup_requested && $row->version === $version, 409, 'Upload bytes are incomplete, changed or unavailable.');
            abort_unless($row->category === 'text' && $row->materialized_bytes > 0 && $row->materialized_bytes <= config('storage_admission.file_bytes.text'), 422, 'This admission accepts only text uploads within the selected limit.');
            abort_unless(is_string($row->payload_identity), 409);
            $file = $this->capacity->readTemporary($row->temporaryKey(), $row->payload_identity);
            try {
                $body = stream_get_contents($file, config('storage_admission.file_bytes.text') + 1);
                abort_unless(is_string($body) && strlen($body) === $row->materialized_bytes, 409, 'Quarantined bytes changed or are incomplete.');
                abort_unless(mb_check_encoding($body, 'UTF-8') && preg_match('/[\x00-\x08\x0b\x0c\x0e-\x1f\x7f]/', $body) === 0, 422, 'Only plain UTF-8 text is supported.');
                $mime = (new \finfo(FILEINFO_MIME_TYPE))->buffer($body);
                // libmagic labels very short plain text as application/octet-stream.
                abort_unless($mime === 'text/plain' || (strlen($body) < 4 && $mime === 'application/octet-stream'), 422, 'The detected file type is not plain text.');
                $artifact = new Artifact;
                $artifact->forceFill(['id' => Uuid::uuid7()->getBytes(), 'owner_id' => $user->id, 'reservation_id' => $row->id, 'reservation_version' => $version,
                    'name' => $name, 'storage_key' => $row->temporaryKey(), 'sha256' => hash('sha256', $body, true), 'size_bytes' => strlen($body),
                    'detected_mime' => 'text/plain', 'locale' => $locale, 'state' => 'usable', 'version' => 1])->save();
                DB::table('storage_references')->insert(['reservation_id' => $row->id, 'owner_id' => $user->id, 'consumer_type' => 'artifact', 'consumer_id' => $artifact->id, 'created_at' => now()]);
                $this->saveState($row, 'protected', $row->materialized_bytes);
                IdentityAudit::record('storage.text_admitted', $user, null, ['artifact_id' => (string) Uuid::fromBytes($artifact->id), 'bytes' => strlen($body)]);

                return ['artifact' => $artifact->publicData(), 'created' => true];
            } finally {
                fclose($file);
            }
        });
    }

    public function reserve(User $actor, SessionContext $context, string $operationId, string $category, int $bytes): StorageReservation
    {
        $operation = DomainUuid::bytes($operationId);

        return $this->locked($actor, $context, function ($global, $account, $user) use ($operation, $category, $bytes) {
            $existing = StorageReservation::query()->where('owner_id', $user->id)->where('operation_id', $operation)->lockForUpdate()->first();
            if ($existing) {
                abort_unless($existing->category === $category && $existing->bytes === $bytes, 409, 'This operation already has different reservation inputs.');

                return $existing;
            }
            $policy = DB::table('storage_policies')->where('id', 1)->first();
            abort_unless($policy !== null, 503, 'Storage policy is unavailable.');
            $limits = json_decode($policy->file_bytes_json, true, flags: JSON_THROW_ON_ERROR);
            $ceilings = config('storage_admission.file_bytes');
            abort_unless(is_array($limits) && array_keys($limits) !== [] && is_array($ceilings), 503);
            foreach ($ceilings as $kind => $ceiling) {
                abort_unless(isset($limits[$kind]) && is_int($limits[$kind]) && $limits[$kind] > 0 && $limits[$kind] <= $ceiling, 503, 'Storage policy is unavailable.');
            }
            abort_unless(isset($ceilings[$category]) && $bytes > 0 && $bytes <= $limits[$category], 422, 'The selected file limit was exceeded.');
            abort_unless($policy->global_bytes > 0 && $policy->global_bytes <= config('storage_admission.global_bytes')
                && $policy->user_bytes > 0 && $policy->user_bytes <= config('storage_admission.user_bytes'), 503);
            abort_if($global->used_bytes + $global->reserved_bytes + $bytes > $policy->global_bytes
                || $account->used_bytes + $account->reserved_bytes + $bytes > $policy->user_bytes, 409, 'Storage allowance is unavailable.');
            $disk = $this->capacity->snapshot();
            $reserve = max(config('storage_admission.minimum_free_bytes'), (int) ceil($disk['total'] * config('storage_admission.minimum_free_percent') / 100));
            // Physical free space already excludes materialized bytes. Only outstanding
            // future reservations are subtracted, under the same global lock.
            abort_if($reserve > $disk['free'] - $global->reserved_bytes - $bytes, 409, 'Disk reserve must be preserved.');
            $reservation = new StorageReservation;
            $reservation->forceFill(['id' => Uuid::uuid7()->getBytes(), 'owner_id' => $user->id, 'operation_id' => $operation,
                'category' => $category, 'bytes' => $bytes, 'materialized_bytes' => 0, 'state' => 'reserved', 'version' => 1,
                'policy_version' => $policy->version, 'expires_at' => now()->addHour()])->save();
            $this->adjust($global, $account, $bytes, 0);
            IdentityAudit::record('storage.reserved', $user, null, ['reservation_id' => (string) Uuid::fromBytes($reservation->id), 'bytes' => $bytes]);

            return $reservation;
        });
    }

    // Internal writer seam only: no HTTP route may assert that bytes are materialized
    // or references are protected. Future producers must bound writes to the ticket.
    public function materialize(User $actor, SessionContext $context, string $id): StorageReservation
    {
        return $this->locked($actor, $context, function ($global, $account, $user) use ($id) {
            $row = $this->owned($user, $id);
            abort_unless(in_array($row->state, ['reserved', 'protected', 'finalized'], true), 409);
            if ($row->materialized_bytes > 0) {
                return $row;
            }
            $size = $this->capacity->temporarySize($row->temporaryKey());
            abort_unless($size > 0 && $size <= $row->bytes, 409, 'Temporary content does not fit its reservation.');
            $row->payload_identity = $this->capacity->inspectTemporary($row->temporaryKey())['identity'];
            $this->adjust($global, $account, -$row->bytes, $size);
            $this->saveState($row, $row->state === 'protected' ? 'protected' : 'finalized', $size);
            IdentityAudit::record('storage.materialized', $user, null, ['reservation_id' => $id, 'bytes' => $size]);

            return $row;
        });
    }

    public function protect(User $actor, SessionContext $context, string $id): StorageReservation
    {
        return $this->locked($actor, $context, function ($global, $account, $user) use ($id) {
            $row = $this->owned($user, $id);
            abort_unless(in_array($row->state, ['reserved', 'finalized', 'protected'], true), 409);
            $row->legacy_protected = true;
            $row->save();
            if ($row->state !== 'protected') {
                $this->saveState($row, 'protected', $row->materialized_bytes);
                IdentityAudit::record('storage.protected', $user, null, ['reservation_id' => $id]);
            }

            return $row;
        });
    }

    public function release(User $actor, SessionContext $context, string $id): StorageReservation
    {
        $this->cleanupBoundary();
        $held = $this->capacity->acquireReconciliationBarrier();
        try {
            $row = $this->locked($actor, $context, function ($global, $account, $user) use ($id) {
                $row = $this->owned($user, $id);
                if ($row->state === 'released') {
                    return $row;
                }
                abort_unless(in_array($row->state, ['reserved', 'finalized'], true), 409, 'Protected or uncertain work cannot be released.');
                abort_if($this->referenced($row), 409);

                return $this->cleanupIntent($row, $user, $id, true);
            });
            if ($row->state !== 'released') {
                $row = $this->completeCleanup($actor, $context, $id);
            }
        } finally {
            foreach ($held as $file) {
                fclose($file);
            }
        }
        abort_if($row->state === 'uncertain', 503, 'Cleanup is uncertain; capacity remains held.');

        return $row;
    }

    public function claimReceivedPayload(User $actor, SessionContext $context, string $id, string $token, $file): void
    {
        $this->locked($actor, $context, function ($global, $account, $user) use ($id, $token, $file) {
            $row = $this->receiving($user, $id, $token);
            $stat = fstat($file);
            $payload = $this->capacity->inspectTemporary($row->temporaryKey());
            abort_unless(is_array($stat) && $payload['exists'] && hash_equals($payload['identity'], hash('sha256', $stat['dev'].':'.$stat['ino'], true)), 409);
            $row->payload_identity = $payload['identity'];
            $row->save();
        });
    }

    /** @return array{reservation: StorageReservation, token: string} */
    public function beginReceive(User $actor, SessionContext $context, string $id, ?int $declared): array
    {
        return $this->locked($actor, $context, function ($global, $account, $user) use ($id, $declared) {
            $row = $this->owned($user, $id);
            abort_unless($row->state === 'reserved' && $row->expires_at->isFuture(), 409, 'This ticket cannot receive content.');
            abort_if($declared !== null && $declared > $row->bytes, 413, 'Content exceeds its reserved allowance.');
            $token = bin2hex(random_bytes(32));
            $row->receive_token_hash = hash('sha256', $token, true);
            $this->saveState($row, 'receiving', 0);

            return ['reservation' => $row, 'token' => $token];
        });
    }

    // Only the worker holding this internal receipt may write/finalize/abort.
    // The receipt is never accepted from, or returned to, an HTTP client.
    public function writeReceivedChunk(User $actor, SessionContext $context, string $id, string $token, $file, string $chunk): void
    {
        $this->locked($actor, $context, function ($global, $account, $user) use ($id, $token, $file, $chunk) {
            $row = $this->receiving($user, $id, $token);
            $position = ftell($file);
            abort_unless(is_int($position) && $position + strlen($chunk) <= $row->bytes, 413, 'Content exceeds its reserved allowance.');
            $disk = $this->capacity->snapshot();
            $reserve = max(config('storage_admission.minimum_free_bytes'), (int) ceil($disk['total'] * config('storage_admission.minimum_free_percent') / 100));
            abort_if($reserve > $disk['free'] - strlen($chunk), 409, 'Disk reserve must be preserved.');
            $offset = 0;
            while ($offset < strlen($chunk)) {
                $written = fwrite($file, substr($chunk, $offset));
                abort_unless(is_int($written) && $written > 0, 503, 'Temporary storage write failed.');
                $offset += $written;
            }
            abort_unless(fflush($file), 503, 'Temporary storage write failed.');
        });
    }

    public function finishReceive(User $actor, SessionContext $context, string $id, string $token, ?Closure $complete = null): StorageReservation
    {
        return $this->locked($actor, $context, function ($global, $account, $user) use ($id, $token, $complete) {
            $row = $this->receiving($user, $id, $token);
            $size = $this->capacity->temporarySize($row->temporaryKey());
            abort_unless($size > 0 && $size <= $row->bytes, 413, 'Content does not fit its reserved allowance.');
            $identity = $this->capacity->inspectTemporary($row->temporaryKey())['identity'];
            abort_unless(is_string($row->payload_identity) && is_string($identity) && hash_equals($row->payload_identity, $identity), 409);
            $this->adjust($global, $account, -$row->bytes, $size);
            $row->receive_token_hash = null;
            $this->saveState($row, 'finalized', $size);
            IdentityAudit::record('storage.received', $user, null, ['reservation_id' => $id, 'bytes' => $size]);
            // Trusted internal completion commits artifact protection before any
            // finalized output can be observed by a concurrent cleanup request.
            if ($complete !== null) {
                $complete($row, $user);
            }

            return $row;
        });
    }

    public function abortReceive(User $actor, string $id, string $token, bool $created): void
    {
        $this->cleanupBoundary();
        // Cleanup may finish after account revocation, but only with the exact
        // worker receipt. It grants no read/content/administrative authority.
        $this->locked($actor, null, function ($global, $account, $user) use ($id, $token, $created) {
            $row = $this->receiving($user, $id, $token);
            $this->cleanupIntent($row, $user, $id, $created);
        });
        // The worker still owns its copy slot. Acquiring the all-slot barrier
        // here would deadlock; its exact receipt fenced the row above instead.
        $this->completeCleanup($actor, null, $id);
    }

    private function receiving(User $user, string $id, string $token): StorageReservation
    {
        $row = $this->owned($user, $id);
        abort_unless($row->state === 'receiving' && is_string($row->receive_token_hash)
            && hash_equals($row->receive_token_hash, hash('sha256', $token, true)), 409, 'Receiving ownership is unavailable.');

        return $row;
    }

    private function owned(User $user, string $id): StorageReservation
    {
        return StorageReservation::query()->whereKey(DomainUuid::bytes($id))->where('owner_id', $user->id)->lockForUpdate()->firstOrFail();
    }

    private function saveState(StorageReservation $row, string $state, int $materialized): void
    {
        abort_if($row->version >= 9007199254740991, 409);
        $row->forceFill(['state' => $state, 'materialized_bytes' => $materialized, 'version' => $row->version + 1])->save();
    }

    private function adjust(stdClass $global, stdClass $account, int $reserved, int $used): void
    {
        foreach ([$global, $account] as $row) {
            $nextReserved = (int) $row->reserved_bytes + $reserved;
            $nextUsed = (int) $row->used_bytes + $used;
            abort_if($nextReserved < 0 || $nextUsed < 0 || $nextReserved + $nextUsed > 9007199254740991 || $row->version >= 9007199254740991, 409);
            DB::table('storage_accounts')->where('scope', $row->scope)->where('subject_key', $row->subject_key)
                ->update(['reserved_bytes' => $nextReserved, 'used_bytes' => $nextUsed, 'version' => $row->version + 1]);
        }
    }

    /** @template T
     * @param  Closure(stdClass, stdClass, User): T  $effect
     * @return T
     */
    private function locked(User $actor, ?SessionContext $context, Closure $effect): mixed
    {
        return DB::transaction(function () use ($actor, $context, $effect) {
            $global = DB::table('storage_accounts')->where('scope', 'global')->where('subject_key', 'core')->lockForUpdate()->first();
            abort_unless($global !== null, 503, 'Storage ledger is unavailable.');
            $user = User::query()->whereKey($actor->id)->lockForUpdate()->firstOrFail();
            abort_unless($context === null || $context->admitted($user), 403);
            DB::table('storage_accounts')->insertOrIgnore(['scope' => 'user', 'subject_key' => $user->getAuthIdentifier()]);
            $account = DB::table('storage_accounts')->where('scope', 'user')->where('subject_key', $user->getAuthIdentifier())->lockForUpdate()->first();
            abort_unless($account !== null, 503);

            return $effect($global, $account, $user);
        });
    }
}
