<?php

namespace Tests\Concerns;

use App\Auth\SessionAuthentication;
use App\Models\User;

trait AuthenticatesAccounts
{
    protected function signedIn(User $user, bool $factor = false): static
    {
        $this->actingAs($user)->withSession([
            'auth.started_at' => now()->timestamp, 'auth.last_seen_at' => now()->timestamp,
            'auth.password_fingerprint' => hash('sha256', (string) $user->password_hash),
            'auth.password_confirmed_at' => now()->timestamp,
            'auth.factor' => $factor ? SessionAuthentication::factorFingerprint($user) : '',
        ]);

        return $this;
    }
}
