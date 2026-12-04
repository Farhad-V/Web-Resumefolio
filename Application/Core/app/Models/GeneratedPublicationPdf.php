<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Ramsey\Uuid\Uuid;

/** @property array<string, mixed> $inputs_json */
class GeneratedPublicationPdf extends Model
{
    public $incrementing = false;

    protected $keyType = 'string';

    protected $hidden = ['inputs_json', 'input_sha256', 'worker_token_hash', 'worker_identity', 'reservation_id', 'owner_id', 'operation_id'];

    protected function casts(): array
    {
        return ['inputs_json' => 'array'];
    }

    public function publicData(): array
    {
        return ['id' => (string) Uuid::fromBytes($this->id), 'publicationId' => (string) Uuid::fromBytes($this->publication_id), 'locale' => $this->inputs_json['locale'],
            'state' => $this->state, 'artifactId' => $this->artifact_id === null ? null : (string) Uuid::fromBytes($this->artifact_id), 'recoverySupported' => $this->state === 'processing' && $this->worker_identity !== null];
    }
}
