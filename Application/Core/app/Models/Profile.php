<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Ramsey\Uuid\Uuid;

/** @property array{entries: list<array{id: string, text: string}>} $content_json */
class Profile extends Model
{
    public $incrementing = false;

    protected $keyType = 'string';

    protected function casts(): array
    {
        return ['content_json' => 'array'];
    }

    public static function createFor(User $owner): self
    {
        $profile = new self;
        $profile->forceFill(['id' => Uuid::uuid7()->getBytes(), 'owner_id' => $owner->getKey(), 'version' => 1, 'content_json' => ['entries' => []]])->save();

        return $profile;
    }
}
