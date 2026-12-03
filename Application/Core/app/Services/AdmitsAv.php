<?php

namespace App\Services;

use App\Auth\SessionContext;
use App\Models\Artifact;
use App\Models\User;
use App\Support\DomainUuid;
use App\Support\IdentityAudit;
use Illuminate\Support\Facades\DB;
use Ramsey\Uuid\Uuid;

trait AdmitsAv
{
    public function beginAv(User $actor, SessionContext $context, string $id, int $version, string $name, ?string $locale): array
    {
        $this->cleanupBoundary();

        return $this->locked($actor, $context, function ($global, $account, $user) use ($id, $version, $name, $locale) {
            $row = $this->owned($user, $id);
            $artifact = Artifact::query()->where('reservation_id', $row->id)->where('owner_id', $user->id)->lockForUpdate()->first();
            if ($artifact) {
                $attempt = DB::table('av_admissions')->where('artifact_id', $artifact->id)->where('owner_id', $user->id)->lockForUpdate()->first();
                abort_unless($attempt && $attempt->state === 'complete' && $artifact->state === 'usable' && $artifact->name === $name
                    && $artifact->locale === $locale && (int) $artifact->reservation_version === $version, 409, 'This media already has different inputs or an unavailable validation. Check the saved library state.');

                return ['complete' => true, 'artifact' => $artifact->publicData()];
            }
            abort_unless($row->state === 'finalized' && ! $row->cleanup_requested && $row->version === $version, 409, 'media bytes are incomplete, changed or unavailable.');
            $policy = DB::table('storage_policies')->where('id', 1)->first();
            $limit = $policy ? (json_decode($policy->file_bytes_json, true, flags: JSON_THROW_ON_ERROR)[$row->category] ?? null) : null;
            abort_unless(is_int($limit) && $limit > 0 && $limit <= config('storage_admission.file_bytes.'.$row->category), 503);
            abort_unless(in_array($row->category, ['audio', 'video'], true) && $row->materialized_bytes > 0 && $row->materialized_bytes <= $limit, 422, 'The media exceeds its current selected allowance.');
            abort_unless(is_string($row->payload_identity), 409);
            $input = $this->capacity->readTemporary($row->temporaryKey(), $row->payload_identity);
            try {
                $header = fread($input, 4096);
                $mime = AvValidator::header($header, $name, $row->category);
                rewind($input);
                $hashContext = hash_init('sha256');
                $length = hash_update_stream($hashContext, $input);
                abort_unless($length === $row->materialized_bytes, 409, 'Quarantined media bytes changed.');
                $hash = hash_final($hashContext, true);
            } finally {
                fclose($input);
            }
            $artifact = new Artifact;
            $artifact->forceFill(['id' => Uuid::uuid7()->getBytes(), 'owner_id' => $user->id, 'reservation_id' => $row->id, 'reservation_version' => $version,
                'name' => $name, 'storage_key' => $row->temporaryKey(), 'sha256' => $hash, 'size_bytes' => $row->materialized_bytes,
                'detected_mime' => $mime, 'locale' => $locale, 'state' => 'quarantined', 'version' => 1])->save();
            $token = bin2hex(random_bytes(32));
            DB::table('av_admissions')->insert(['artifact_id' => $artifact->id, 'owner_id' => $user->id, 'state' => 'preparing',
                'worker_token_hash' => hash('sha256', $token, true), 'created_at' => now(), 'updated_at' => now()]);
            DB::table('storage_references')->insert(['reservation_id' => $row->id, 'owner_id' => $user->id, 'consumer_type' => 'artifact', 'consumer_id' => $artifact->id, 'created_at' => now()]);
            $this->saveState($row, 'protected', $row->materialized_bytes);
            IdentityAudit::record('storage.av_staged', $user, null, ['artifact_id' => (string) Uuid::fromBytes($artifact->id)]);

            return ['complete' => false, 'artifactId' => (string) Uuid::fromBytes($artifact->id), 'token' => $token,
                'key' => $row->temporaryKey(), 'identity' => $row->payload_identity, 'hash' => $hash];
        });
    }

    public function finishAv(User $actor, ?SessionContext $context, array $receipt, bool $valid): array
    {
        return $this->locked($actor, $context, function ($global, $account, $user) use ($receipt, $valid, $context) {
            $artifact = Artifact::query()->whereKey(DomainUuid::bytes($receipt['artifactId']))->where('owner_id', $user->id)->lockForUpdate()->firstOrFail();
            $attempt = DB::table('av_admissions')->where('artifact_id', $artifact->id)->where('owner_id', $user->id)->lockForUpdate()->firstOrFail();
            if (! $valid && $attempt->state !== 'preparing') {
                return $artifact->publicData();
            }
            abort_unless($attempt->state === 'preparing' && $artifact->state === 'quarantined' && is_string($attempt->worker_token_hash)
                && hash_equals($attempt->worker_token_hash, hash('sha256', $receipt['token'], true)), 409);
            if ($valid) {
                abort_unless($context !== null, 403);
                abort_unless(hash_equals($artifact->sha256, $receipt['hash']), 409);
                fclose(app(ArtifactContent::class)->verified($artifact));
            }
            $artifact->forceFill(['state' => $valid ? 'usable' : 'failed', 'version' => 2])->save();
            DB::table('av_admissions')->where('artifact_id', $artifact->id)->update(['state' => $valid ? 'complete' : 'failed', 'worker_token_hash' => null, 'updated_at' => now()]);
            IdentityAudit::record($valid ? 'storage.av_admitted' : 'storage.av_failed', $user, null, ['artifact_id' => $receipt['artifactId']]);

            return $artifact->publicData();
        });
    }
}
