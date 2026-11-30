<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use Ramsey\Uuid\Uuid;

/** @property Carbon $expires_at */
class StorageReservation extends Model
{
    protected $hidden = ['receive_token_hash', 'payload_identity'];

    public $incrementing = false;

    protected $keyType = 'string';

    protected function casts(): array
    {
        return ['bytes' => 'integer', 'materialized_bytes' => 'integer', 'version' => 'integer', 'policy_version' => 'integer', 'expires_at' => 'datetime', 'cleanup_requested' => 'boolean', 'legacy_protected' => 'boolean'];
    }

    public function publicData(): array
    {
        return ['id' => (string) Uuid::fromBytes($this->id), 'operationId' => (string) Uuid::fromBytes($this->operation_id),
            'category' => $this->category, 'bytes' => $this->bytes, 'materializedBytes' => $this->materialized_bytes,
            'state' => $this->state, 'version' => $this->version, 'expiresAt' => $this->expires_at->toIso8601String()];
    }

    public function temporaryKey(): string
    {
        return 'reservations/'.(string) Uuid::fromBytes($this->id).'/payload';
    }
}
