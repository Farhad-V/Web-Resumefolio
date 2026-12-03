<?php

namespace App\Services;

use App\Models\Artifact;
use App\Models\StorageReservation;

class ArtifactContent
{
    public function __construct(private StorageCapacity $capacity) {}

    // Called with current owner authority and artifact lock inside a transaction.
    public function read(Artifact $artifact): string
    {
        $file = $this->verified($artifact);
        try {
            return stream_get_contents($file);
        } finally {
            fclose($file);
        }
    }

    /** @return resource */
    public function verified(Artifact $artifact)
    {
        $reservation = StorageReservation::query()->whereKey($artifact->reservation_id)->where('owner_id', $artifact->owner_id)->lockForUpdate()->firstOrFail();
        $limit = match ($artifact->detected_mime) {
            'text/plain' => 2097152,
            'application/pdf' => 15728640,
            'audio/mpeg' => 52428800,
            'video/mp4', 'video/webm' => 262144000,
            'image/jpeg', 'image/png', 'image/webp' => 10485760,
            default => 0,
        };
        abort_unless($reservation->state === 'protected' && ! $reservation->cleanup_requested && is_string($reservation->payload_identity)
            && $artifact->storage_key === $reservation->temporaryKey() && $artifact->size_bytes > 0 && $artifact->size_bytes <= $limit
            && $reservation->materialized_bytes === (int) $artifact->size_bytes, 409, 'This file is unavailable.');
        $file = $this->capacity->readTemporary($reservation->temporaryKey(), $reservation->payload_identity);
        try {
            $hash = hash_init('sha256');
            $length = hash_update_stream($hash, $file);
            abort_unless($length === (int) $artifact->size_bytes && hash_equals($artifact->sha256, hash_final($hash, true)) && rewind($file), 409, 'This file changed and cannot be served.');

            return $file;
        } catch (\Throwable $exception) {
            fclose($file);
            throw $exception;
        }
    }
}
