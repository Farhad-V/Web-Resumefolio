<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Ramsey\Uuid\Uuid;

/** @property array{title: string, locale: string, version: int, entries: list<array{id: string, text: string}>} $inputs_json */
class GeneratedDraftPdf extends Model
{
    public $incrementing = false;

    protected $keyType = 'string';

    protected $hidden = ['inputs_json', 'input_sha256', 'worker_token_hash', 'reservation_id', 'owner_id', 'operation_id'];

    protected function casts(): array
    {
        return ['inputs_json' => 'array', 'source_version' => 'integer'];
    }

    public function publicData(): array
    {
        return ['id' => (string) Uuid::fromBytes($this->id), 'sourceVersion' => $this->source_version, 'locale' => $this->inputs_json['locale'],
            'state' => $this->state, 'artifactId' => $this->artifact_id === null ? null : (string) Uuid::fromBytes($this->artifact_id)];
    }
}
