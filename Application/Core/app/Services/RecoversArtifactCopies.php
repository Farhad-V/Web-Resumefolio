<?php

namespace App\Services;

use App\Models\Artifact;
use App\Models\StorageReservation;
use App\Models\User;
use App\Support\CopyRecoveryTarget;
use App\Support\DomainUuid;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Ramsey\Uuid\Uuid;

trait RecoversArtifactCopies
{
    // Operator-only, authenticated source evidence. No HTTP route or hash-only fallback.
    public function artifactCopyProof(User $owner, string $id, string $snapshot): string
    {
        abort_unless(CopyRecoveryTarget::recognized(app()->environment(), config('database.connections.mysql.database')) && Uuid::isValid($snapshot), 403);

        return $this->withCopyRecoveryLocks(function () use ($owner, $id, $snapshot) {
            return $this->locked($owner, null, function ($global, $account, $user) use ($id, $snapshot) {
                [$artifact, $rows, $expected, $image] = $this->copyRecoveryRecords($user, $id);
                $payload = $this->copyRecoveryStamp($artifact, $rows, $user, $global, $account, $image);
                $files = [];
                try {
                    foreach ($rows as $row) {
                        $files[] = $file = $this->capacity->readTemporary($row->temporaryKey(), $row->payload_identity);
                        $this->verifyRecoveryFile($row, $file, $row->payload_identity, $expected[$row->id]);
                    }

                    // EncryptString authenticates the source statement with the existing application key.
                    return Crypt::encryptString(json_encode(['format' => 'artifact-copy-v1', 'environment' => app()->environment(), 'database' => config('database.connections.mysql.database'), 'snapshot' => $snapshot, 'owner' => $user->getAuthIdentifier(),
                        'artifact' => $id, 'stamp' => $payload], JSON_THROW_ON_ERROR));
                } finally {
                    foreach ($files as $file) {
                        fclose($file);
                    }
                }
            });
        });
    }

    public function recoverArtifactCopy(User $owner, string $id, string $proof, string $target, ?string $token, bool $apply, string $review): array
    {
        CopyRecoveryTarget::maintenance($target);
        abort_unless(preg_match('/\AGH-[1-9][0-9]*(?:-[A-Za-z0-9]{1,32})?\z/', $review) === 1 && strlen($proof) <= 60000, 422);
        try {
            $source = json_decode(Crypt::decryptString($proof), true, 16, JSON_THROW_ON_ERROR);
        } catch (\Throwable) {
            abort(409, 'Source proof is not authentic or readable.');
        }
        abort_unless(is_array($source) && ($source['format'] ?? null) === 'artifact-copy-v1' && is_string($source['snapshot'] ?? null) && Uuid::isValid($source['snapshot'])
            && ($source['environment'] ?? null) === app()->environment() && ($source['database'] ?? null) === config('database.connections.mysql.database')
            && ($source['owner'] ?? null) === $owner->getAuthIdentifier() && ($source['artifact'] ?? null) === $id && is_string($source['stamp'] ?? null), 409, 'Source proof scope does not match.');

        return $this->withCopyRecoveryLocks(function () use ($owner, $id, $proof, $source, $target, $token, $apply, $review) {
            return $this->locked($owner, null, function ($global, $account, $user) use ($id, $proof, $source, $target, $token, $apply, $review) {
                [$artifact, $rows, $expected, $image] = $this->copyRecoveryRecords($user, $id);
                abort_unless(hash_equals($source['stamp'], $this->copyRecoveryStamp($artifact, $rows, $user, $global, $account, $image)), 409, 'The restored ledger, authority or references differ from the source proof.');
                $root = rtrim(Storage::disk('local')->path(''), DIRECTORY_SEPARATOR);
                $rootStat = @lstat($root);
                abort_unless(is_array($rootStat) && realpath($root) === $root && ($rootStat['mode'] & 0170000) === 0040000, 409);
                $files = [];
                try {
                    $identities = [];
                    foreach ($rows as $row) {
                        $observed = $this->capacity->inspectTemporary($row->temporaryKey());
                        abort_unless($observed['exists'] && is_string($observed['identity']) && ! hash_equals($row->payload_identity, $observed['identity']), 409, 'A copied payload with a new identity is required.');
                        $files[] = $file = $this->capacity->readTemporary($row->temporaryKey(), $observed['identity']);
                        $this->verifyRecoveryFile($row, $file, $observed['identity'], $expected[$row->id]);
                        $identities[] = bin2hex($observed['identity']);
                    }
                    $preview = hash_hmac('sha256', json_encode([$source['snapshot'], hash('sha256', $proof), $target, $review, $source['stamp'],
                        $root, $rootStat['dev'], $rootStat['ino'], $identities], JSON_THROW_ON_ERROR), Crypt::getKey());
                    abort_if($apply && (! is_string($token) || ! hash_equals($preview, $token)), 409, 'The preview no longer matches this target.');
                    // All canonical copies pass together, with held descriptors and a second path/content check.
                    foreach ($rows as $index => $row) {
                        clearstatcache(true, $root);
                        $currentRoot = @lstat($root);
                        abort_unless(is_array($currentRoot) && $currentRoot['dev'] === $rootStat['dev'] && $currentRoot['ino'] === $rootStat['ino'], 409, 'Private storage root changed during recovery.');
                        $identity = hex2bin($identities[$index]);
                        abort_unless(is_string($identity), 409);
                        $this->verifyRecoveryFile($row, $files[$index], $identity, $expected[$row->id]);
                        if ($apply) {
                            $row->payload_identity = $identity;
                            $row->version++;
                            $row->save();
                        }
                    }
                    if ($apply) {
                        $artifact->version++;
                        $artifact->save();
                        DB::table('audit_events')->insert(['id' => Uuid::uuid7()->getBytes(), 'actor_id' => null, 'resource_id' => $artifact->id,
                            'event_type' => 'storage.copy_recovered', 'outcome' => 'accepted', 'metadata_json' => json_encode(['review' => $review, 'snapshot' => $source['snapshot'],
                                'target' => $target, 'proof_sha256' => hash('sha256', $proof), 'owner_id' => $user->getAuthIdentifier(), 'copies' => count($rows)], JSON_THROW_ON_ERROR), 'occurred_at' => now()->format('Y-m-d H:i:s.u')]);
                    }

                    return ['outcome' => $apply ? 'recovered' : 'eligible', 'snapshotId' => $source['snapshot'], 'artifactId' => $id, 'version' => (int) $artifact->version, 'copies' => count($rows), 'previewToken' => $preview];
                } finally {
                    foreach ($files as $file) {
                        fclose($file);
                    }
                }
            });
        });
    }

    private function withCopyRecoveryLocks(\Closure $effect): mixed
    {
        $held = [$this->capacity->acquireImageProcessor()];
        try {
            $held[] = $this->capacity->acquirePdfProcessor();
            $held[] = $this->capacity->acquireAvProcessor();
            array_push($held, ...$this->capacity->acquireReconciliationBarrier());

            return $effect();
        } finally {
            foreach ($held as $file) {
                fclose($file);
            }
        }
    }

    private function copyRecoveryRecords(User $user, string $id): array
    {
        $artifact = Artifact::query()->whereKey(DomainUuid::bytes($id))->where('owner_id', $user->id)->lockForUpdate()->firstOrFail();
        abort_unless($artifact->state === 'usable' && $artifact->version < 9007199254740991, 409);
        $image = DB::table('image_admissions')->where('artifact_id', $artifact->id)->where('owner_id', $user->id)->lockForUpdate()->first();
        abort_if($image && ($image->state !== 'complete' || $image->output_reservation_id !== $artifact->reservation_id), 409);
        $expected = [$artifact->reservation_id => ['hash' => $artifact->sha256, 'size' => (int) $artifact->size_bytes]];
        if ($image) {
            $expected[$image->source_reservation_id] = ['hash' => $image->source_sha256, 'size' => null];
        }
        $rows = StorageReservation::query()->where('owner_id', $user->id)->whereIn('id', array_keys($expected))->orderBy('id')->lockForUpdate()->get();
        abort_unless($rows->count() === count($expected), 409);
        foreach ($rows as $row) {
            abort_unless($row->state === 'protected' && ! $row->cleanup_requested && ! $row->legacy_protected && is_string($row->payload_identity)
                && $row->materialized_bytes > 0 && $row->materialized_bytes <= config('storage_admission.file_bytes.'.$row->category) && $row->version < 9007199254740991, 409);
            abort_unless(DB::table('storage_references')->where('reservation_id', $row->id)->where('owner_id', $user->id)->where('consumer_type', 'artifact')->where('consumer_id', $artifact->id)->exists(), 409);
        }
        $canonical = $rows->firstWhere('id', $artifact->reservation_id);
        abort_unless($canonical !== null && $artifact->storage_key === $canonical->temporaryKey(), 409);

        return [$artifact, $rows, $expected, $image];
    }

    private function copyRecoveryStamp($artifact, $rows, $user, $global, $account, $image): string
    {
        $references = DB::table('storage_references')->whereIn('reservation_id', $rows->modelKeys())->orderBy('reservation_id')->orderBy('consumer_type')->orderBy('consumer_id')->get()->all();

        return hash('sha256', serialize([$artifact->getRawOriginal(), $rows->map(fn ($row) => $row->getRawOriginal())->all(), $user->getRawOriginal(), (array) $global, (array) $account, (array) $image, $references]));
    }

    private function verifyRecoveryFile($row, $file, string $identity, array $expected): void
    {
        $root = rtrim(Storage::disk('local')->path(''), DIRECTORY_SEPARATOR);
        abort_unless(realpath($root) === $root, 409, 'Private storage must have a canonical confined root.');
        $directory = dirname(Storage::disk('local')->path($row->temporaryKey()));
        while (strlen($directory) >= strlen($root)) {
            $directoryStat = @lstat($directory);
            abort_unless(is_array($directoryStat) && ($directoryStat['mode'] & 0170000) === 0040000 && ($directoryStat['mode'] & 0022) === 0
                && $directoryStat['uid'] === posix_geteuid(), 409, 'Private directories must be runtime-owned and not writable by other users.');
            $directory = dirname($directory);
        }
        $current = $this->capacity->inspectTemporary($row->temporaryKey());
        $stat = fstat($file);
        abort_unless($current['exists'] && is_string($current['identity']) && hash_equals($identity, $current['identity']) && is_array($stat)
            && ($stat['mode'] & 0170000) === 0100000 && (int) $stat['nlink'] === 1 && ($stat['mode'] & 0022) === 0 && $stat['uid'] === posix_geteuid()
            && hash_equals($identity, hash('sha256', $stat['dev'].':'.$stat['ino'], true)) && $stat['size'] === $row->materialized_bytes && rewind($file), 409, 'The copied payload path or identity is not stable.');
        $hash = hash_init('sha256');
        $size = hash_update_stream($hash, $file, $row->materialized_bytes + 1);
        abort_unless($size === $row->materialized_bytes && ($expected['size'] === null || $size === $expected['size']) && hash_equals($expected['hash'], hash_final($hash, true)), 409, 'The copied payload does not match authenticated canonical bytes.');
    }
}
