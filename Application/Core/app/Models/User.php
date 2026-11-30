<?php

namespace App\Models;

use App\Jobs\SendPasswordRecovery;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Support\Facades\Queue;
use Laravel\Fortify\TwoFactorAuthenticatable;
use Ramsey\Uuid\Uuid;

#[Hidden(['id', 'password_hash', 'two_factor_secret', 'two_factor_recovery_codes'])]
class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, TwoFactorAuthenticatable;

    public $incrementing = false;

    protected $keyType = 'string';

    protected $authPasswordName = 'password_hash';

    // Package sessions store canonical UUIDs; domain foreign keys store bytes.
    public function getAuthIdentifier(): string
    {
        return (string) Uuid::fromBytes($this->getKey());
    }

    public function getEmailForPasswordReset(): string
    {
        return $this->email_normalized;
    }

    public function getEmailAttribute(): string
    {
        return $this->email_normalized;
    }

    public function sendPasswordResetNotification($token): void
    {
        Queue::connection('database')->push(new SendPasswordRecovery($this->getAuthIdentifier(), $token));
    }

    protected function casts(): array
    {
        return ['is_admin' => 'boolean', 'projectforge_entitlement' => 'boolean', 'two_factor_confirmed_at' => 'datetime', 'session_generation' => 'integer'];
    }
}
