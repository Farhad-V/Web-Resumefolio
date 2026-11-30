<?php

namespace Tests\Concerns;

use App\Auth\SessionAuthentication;
use App\Auth\SessionContext;
use App\Models\User;

trait AuthenticatesAccounts
{
    protected function signedIn(User $user, bool $factor = false): static
    {
        $this->actingAs($user)->withSession([
            'auth.started_at' => now()->timestamp, 'auth.last_seen_at' => now()->timestamp,
            'auth.generation' => (int) $user->session_generation,
            'auth.password_fingerprint' => hash('sha256', (string) $user->password_hash),
            'auth.password_confirmed_at' => now()->timestamp,
            'auth.factor' => $factor ? SessionAuthentication::factorFingerprint($user) : '',
        ]);

        return $this;
    }

    protected function contextFor(User $user): SessionContext
    {
        return new SessionContext((int) $user->session_generation, hash('sha256', (string) $user->password_hash), SessionAuthentication::factorFingerprint($user), now()->timestamp, now()->timestamp, now()->timestamp);
    }
}
