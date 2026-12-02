<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Ramsey\Uuid\Uuid;

class Artifact extends Model
{
    public $incrementing = false;

    protected $keyType = 'string';

    protected $hidden = ['storage_key', 'sha256', 'owner_id', 'reservation_id'];

    public function publicData(): array
    {
        return ['id' => (string) Uuid::fromBytes($this->id), 'name' => $this->name, 'sizeBytes' => (int) $this->size_bytes,
            'detectedMime' => $this->detected_mime, 'locale' => $this->locale, 'state' => $this->state, 'version' => (int) $this->version,
            'width' => $this->width === null ? null : (int) $this->width, 'height' => $this->height === null ? null : (int) $this->height];
    }
}
