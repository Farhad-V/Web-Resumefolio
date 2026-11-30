<?php

namespace App\Models;

use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Ramsey\Uuid\Uuid;

#[Hidden(['id', 'password_hash'])]
class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasFactory;

    public $incrementing = false;

    protected $keyType = 'string';

    protected $authPasswordName = 'password_hash';

    // Package sessions store canonical UUIDs; domain foreign keys store bytes.
    public function getAuthIdentifier(): string
    {
        return (string) Uuid::fromBytes($this->getKey());
    }

    protected function casts(): array
    {
        return ['is_admin' => 'boolean', 'projectforge_entitlement' => 'boolean'];
    }
}
