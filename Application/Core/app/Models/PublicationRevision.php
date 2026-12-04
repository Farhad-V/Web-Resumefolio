<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Ramsey\Uuid\Uuid;

/** @property array<string, mixed> $snapshot_json */
class PublicationRevision extends Model
{
    public $incrementing = false;

    public $timestamps = false;

    protected $keyType = 'string';

    protected function casts(): array
    {
        return ['snapshot_json' => 'array', 'revision_no' => 'integer'];
    }

    public function publicData(): array
    {
        return ['id' => (string) Uuid::fromBytes($this->id), 'resumeId' => (string) Uuid::fromBytes($this->resume_id), 'locale' => $this->locale, 'withdrawn' => $this->withdrawn_at !== null,
            'revision' => $this->revision_no, 'snapshot' => $this->snapshot_json];
    }
}
