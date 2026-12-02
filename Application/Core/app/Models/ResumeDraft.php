<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** @property array{entries: list<array{id: string, text: string}>, sourceEntries: array<string, string>} $content_json */
class ResumeDraft extends Model
{
    public $incrementing = false;

    protected $keyType = 'string';

    protected function casts(): array
    {
        return ['content_json' => 'array'];
    }
}
