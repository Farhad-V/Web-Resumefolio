<?php

namespace App\Services;

use App\Models\Artifact;
use App\Models\StorageReservation;
use App\Models\User;
use App\Support\DomainUuid;
use Illuminate\Support\Facades\DB;
use Ramsey\Uuid\Uuid;

trait RebindsArtifactDevice
{
    // Trusted operator seam only. Never exposed as an owner/admin HTTP action.
    public function rebindArtifactDevice(User $owner, string $id, int $from, int $to, ?int $version, bool $apply, string $review): array
    {
        abort_unless($from >= 0 && $to >= 0 && $from !== $to, 422);
        $held = [$this->capacity->acquireImageProcessor()];
        $files = [];
        try {
            $held[] = $this->capacity->acquirePdfProcessor();
            $held[] = $this->capacity->acquireAvProcessor();
            array_push($held, ...$this->capacity->acquireReconciliationBarrier());

            return $this->locked($owner, null, function ($global, $account, $user) use ($id, $from, $to, $version, $apply, $review, &$files) {
                $artifact = Artifact::query()->whereKey(DomainUuid::bytes($id))->where('owner_id', $user->id)->lockForUpdate()->firstOrFail();
                abort_unless($artifact->state === 'usable' && (! $apply || $version === (int) $artifact->version), 409, 'The usable file or preview version changed.');
                abort_if($artifact->version >= 9007199254740991, 409);
                $image = DB::table('image_admissions')->where('artifact_id', $artifact->id)->where('owner_id', $user->id)->lockForUpdate()->first();
                abort_if($image && ($image->state !== 'complete' || $image->output_reservation_id !== $artifact->reservation_id), 409);
                $expected = [$artifact->reservation_id => ['hash' => $artifact->sha256, 'size' => (int) $artifact->size_bytes]];
                if ($image) {
                    $expected[$image->source_reservation_id] = ['hash' => $image->source_sha256, 'size' => null];
                }
                $rows = StorageReservation::query()->where('owner_id', $user->id)->whereIn('id', array_keys($expected))->orderBy('id')->lockForUpdate()->get();
                abort_unless($rows->count() === count($expected), 409);
                $changes = [];
                foreach ($rows as $row) {
                    abort_unless($row->state === 'protected' && ! $row->cleanup_requested && ! $row->legacy_protected && is_string($row->payload_identity)
                        && $row->materialized_bytes > 0 && $row->materialized_bytes <= config('storage_admission.file_bytes.'.$row->category)
                        && $row->version < 9007199254740991, 409, 'Storage attribution is unavailable.');
                    abort_unless(DB::table('storage_references')->where('reservation_id', $row->id)->where('owner_id', $user->id)
                        ->where('consumer_type', 'artifact')->where('consumer_id', $artifact->id)->exists(), 409);
                    $observed = $this->capacity->inspectTemporary($row->temporaryKey());
                    abort_unless($observed['exists'] && is_string($observed['identity']), 409);
                    // This open still verifies path versus held descriptor using the CURRENT device.
                    $file = $this->capacity->readTemporary($row->temporaryKey(), $observed['identity']);
                    $files[] = $file;
                    $stat = fstat($file);
                    abort_unless(is_array($stat) && $stat['dev'] === $to
                        && hash_equals($row->payload_identity, hash('sha256', $from.':'.$stat['ino'], true)), 409, 'The prior device and unchanged inode are not proven.');
                    $hash = hash_init('sha256');
                    $size = hash_update_stream($hash, $file);
                    abort_unless($size === $row->materialized_bytes && ($expected[$row->id]['size'] === null || $size === $expected[$row->id]['size'])
                        && hash_equals($expected[$row->id]['hash'], hash_final($hash, true)), 409, 'Canonical bytes do not match.');
                    $changes[] = ['row' => $row, 'file' => $file, 'identity' => $observed['identity']];
                }
                // All copies pass before any durable update. Recheck every held descriptor/path.
                foreach ($changes as $change) {
                    $row = $change['row'];
                    $current = $this->capacity->inspectTemporary($row->temporaryKey());
                    $stat = fstat($change['file']);
                    abort_unless($current['exists'] && is_string($current['identity']) && is_array($stat)
                        && hash_equals($change['identity'], $current['identity'])
                        && hash_equals($change['identity'], hash('sha256', $stat['dev'].':'.$stat['ino'], true))
                        && $stat['size'] === $row->materialized_bytes, 409, 'The payload changed during review.');
                    if ($apply) {
                        $row->payload_identity = $change['identity'];
                        $row->version++;
                        $row->save();
                    }
                }
                if ($apply) {
                    $artifact->version++;
                    $artifact->save();
                    DB::table('audit_events')->insert(['id' => Uuid::uuid7()->getBytes(), 'actor_id' => null, 'resource_id' => $artifact->id,
                        'event_type' => 'storage.device_rebound', 'outcome' => 'accepted', 'metadata_json' => json_encode(['review' => $review,
                            'artifact_id' => $id, 'owner_id' => $user->getAuthIdentifier(), 'from_device' => $from, 'to_device' => $to, 'copies' => count($changes)], JSON_THROW_ON_ERROR),
                        'occurred_at' => now()->format('Y-m-d H:i:s.u')]);
                }

                return ['outcome' => $apply ? 'rebound' : 'eligible', 'artifactId' => $id, 'version' => (int) $artifact->version, 'copies' => count($changes)];
            });
        } finally {
            foreach (array_merge($files, $held) as $file) {
                fclose($file);
            }
        }
    }
}
