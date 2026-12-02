<?php

namespace App\Services;

use App\Auth\SessionContext;
use App\Models\Artifact;
use App\Models\StorageReservation;
use App\Models\User;
use App\Support\DomainUuid;
use App\Support\IdentityAudit;
use Illuminate\Support\Facades\DB;
use Ramsey\Uuid\Uuid;

/** Image journal operations use the existing global -> actor -> account lock. */
trait AdmitsImages
{
    public function beginImage(User $actor, SessionContext $context, string $id, int $version, string $name, ?string $locale): array
    {
        // A caller-owned transaction would hide the reservation until after disk writes.
        abort_if(DB::transactionLevel() > (app()->runningUnitTests() ? 1 : 0), 409, 'Image validation requires an independent transaction boundary.');

        return $this->locked($actor, $context, function ($global, $account, $user) use ($id, $version, $name, $locale, $context) {
            $source = $this->owned($user, $id);
            $existing = DB::table('image_admissions')->where('source_reservation_id', $source->id)->where('owner_id', $user->id)->lockForUpdate()->first();
            if ($existing) {
                $artifact = Artifact::query()->whereKey($existing->artifact_id)->where('owner_id', $user->id)->firstOrFail();
                abort_unless((int) $existing->source_version === $version && $artifact->name === $name && $artifact->locale === $locale, 409, 'This image admission already has different inputs.');
                abort_unless($existing->state === 'complete' && $artifact->state === 'usable', 409, 'This image has an unfinished or failed validation. Check the saved library state before another upload.');

                return ['complete' => true, 'artifact' => $artifact->publicData()];
            }
            abort_unless($source->state === 'finalized' && $source->version === $version && ! $source->cleanup_requested, 409, 'Image bytes are incomplete, changed or unavailable.');
            abort_unless($source->category === 'image' && $source->materialized_bytes > 0 && $source->materialized_bytes <= config('storage_admission.file_bytes.image'), 422, 'The image exceeds its selected allowance.');
            $policy = DB::table('storage_policies')->where('id', 1)->first();
            abort_unless($policy !== null, 503);
            $limit = json_decode($policy->file_bytes_json, true, flags: JSON_THROW_ON_ERROR)['image'] ?? null;
            abort_unless(is_int($limit) && $limit > 0 && $limit <= config('storage_admission.file_bytes.image'), 503);
            abort_if($source->materialized_bytes > $limit, 422, 'The image exceeds the current image limit.');
            abort_unless(is_string($source->payload_identity), 409);
            $file = $this->capacity->readTemporary($source->temporaryKey(), $source->payload_identity);
            try {
                $body = stream_get_contents($file, config('storage_admission.file_bytes.image') + 1);
                abort_unless(is_string($body) && strlen($body) === $source->materialized_bytes, 409, 'Quarantined image bytes changed.');
                $header = ImageNormalizer::inspect($body, $name);
                $digest = hash('sha256', $body, true);
            } finally {
                fclose($file);
            }
            // This reservation and the journal commit before normalization or writes.
            $output = $this->reserve($user, $context, (string) Uuid::uuid7(), 'image', $limit);
            $artifact = new Artifact;
            $artifact->forceFill(['id' => Uuid::uuid7()->getBytes(), 'owner_id' => $user->id, 'reservation_id' => $source->id, 'reservation_version' => $version,
                'name' => $name, 'storage_key' => $source->temporaryKey(), 'sha256' => $digest, 'size_bytes' => $source->materialized_bytes,
                'detected_mime' => $header['mime'], 'locale' => $locale, 'state' => 'quarantined', 'version' => 1])->save();
            $attempt = Uuid::uuid7();
            $token = bin2hex(random_bytes(32));
            DB::table('image_admissions')->insert(['id' => $attempt->getBytes(), 'owner_id' => $user->id, 'artifact_id' => $artifact->id,
                'source_reservation_id' => $source->id, 'output_reservation_id' => $output->id, 'source_version' => $version, 'source_sha256' => $digest,
                'worker_token_hash' => hash('sha256', $token, true), 'state' => 'preparing', 'created_at' => now(), 'updated_at' => now()]);
            DB::table('storage_references')->insert(['reservation_id' => $source->id, 'owner_id' => $user->id, 'consumer_type' => 'artifact', 'consumer_id' => $artifact->id, 'created_at' => now()]);
            $this->saveState($source, 'protected', $source->materialized_bytes);
            IdentityAudit::record('storage.image_staged', $user, null, ['artifact_id' => (string) Uuid::fromBytes($artifact->id)]);

            return ['complete' => false, 'attemptId' => (string) $attempt, 'token' => $token, 'sourceKey' => $source->temporaryKey(),
                'sourceIdentity' => $source->payload_identity, 'sourceHash' => $digest, 'outputId' => (string) Uuid::fromBytes($output->id), 'outputBytes' => $limit, 'header' => $header];
        });
    }

    // Called only inside the receiver's final transaction, with its exact output row.
    public function completeImage(User $actor, SessionContext $context, array $receipt, StorageReservation $output, array $normalized): void
    {
        $this->locked($actor, $context, function ($global, $account, $user) use ($receipt, $output, $normalized) {
            $attempt = DB::table('image_admissions')->where('id', DomainUuid::bytes($receipt['attemptId']))->where('owner_id', $user->id)->lockForUpdate()->first();
            abort_unless($attempt && $attempt->state === 'preparing' && is_string($attempt->worker_token_hash) && hash_equals($attempt->worker_token_hash, hash('sha256', $receipt['token'], true)) && $attempt->output_reservation_id === $output->id, 409);
            $file = $this->capacity->readTemporary($output->temporaryKey(), $output->payload_identity);
            try {
                $hash = hash_init('sha256');
                $size = hash_update_stream($hash, $file);
                abort_unless($size === $output->materialized_bytes && hash_equals($normalized['sha256'], hash_final($hash, true)), 409, 'Normalized bytes changed.');
            } finally {
                fclose($file);
            }
            $artifact = Artifact::query()->whereKey($attempt->artifact_id)->where('owner_id', $user->id)->lockForUpdate()->firstOrFail();
            $artifact->forceFill(['reservation_id' => $output->id, 'storage_key' => $output->temporaryKey(), 'sha256' => $normalized['sha256'],
                'size_bytes' => $output->materialized_bytes, 'detected_mime' => $normalized['mime'], 'width' => $normalized['width'], 'height' => $normalized['height'], 'state' => 'usable', 'version' => 2])->save();
            DB::table('storage_references')->insert(['reservation_id' => $output->id, 'owner_id' => $user->id, 'consumer_type' => 'artifact', 'consumer_id' => $artifact->id, 'created_at' => now()]);
            $this->saveState($output, 'protected', $output->materialized_bytes);
            DB::table('image_admissions')->where('id', $attempt->id)->update(['state' => 'complete', 'worker_token_hash' => null, 'updated_at' => now()]);
            IdentityAudit::record('storage.image_admitted', $user, null, ['artifact_id' => (string) Uuid::fromBytes($artifact->id), 'bytes' => $output->materialized_bytes]);
        });
    }

    public function failImage(User $actor, array $receipt): void
    {
        // The private worker receipt can only make its own unfinished artifact unavailable.
        $this->locked($actor, null, function ($global, $account, $user) use ($receipt) {
            $attempt = DB::table('image_admissions')->where('id', DomainUuid::bytes($receipt['attemptId']))->where('owner_id', $user->id)->lockForUpdate()->firstOrFail();
            if ($attempt->state !== 'preparing') {
                return;
            }
            abort_unless(is_string($attempt->worker_token_hash) && hash_equals($attempt->worker_token_hash, hash('sha256', $receipt['token'], true)), 409);
            Artifact::query()->whereKey($attempt->artifact_id)->where('owner_id', $user->id)->update(['state' => 'failed', 'version' => 2]);
            DB::table('image_admissions')->where('id', $attempt->id)->update(['state' => 'failed', 'worker_token_hash' => null, 'updated_at' => now()]);
            IdentityAudit::record('storage.image_failed', $user, null, ['artifact_id' => (string) Uuid::fromBytes($attempt->artifact_id)]);
        });
    }
}
