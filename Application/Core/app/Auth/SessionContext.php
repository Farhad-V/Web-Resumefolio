<?php

namespace App\Auth;

use App\Models\User;
use App\Services\SessionRevocation;
use Illuminate\Http\Request;

final readonly class SessionContext
{
    public function __construct(
        public int $generation,
        public string $passwordFingerprint,
        public string $factorProof,
        public int $passwordConfirmedAt,
        public int $startedAt,
        public int $lastSeenAt,
        public string $sessionId = '',
    ) {}

    public static function fromRequest(Request $request): self
    {
        return new self(
            (int) $request->session()->get('auth.generation', 0),
            (string) $request->session()->get('auth.password_fingerprint', ''),
            (string) $request->session()->get('auth.factor', ''),
            (int) $request->session()->get('auth.password_confirmed_at', 0),
            (int) $request->session()->get('auth.started_at', 0),
            (int) $request->session()->get('auth.last_seen_at', 0),
            $request->session()->getId(),
        );
    }

    public function current(User $user): bool
    {
        $now = now()->timestamp;

        return $user->state === 'active' && $this->generation === (int) $user->session_generation
            && $this->startedAt > 0 && $this->startedAt <= $now && $now - $this->startedAt < 43200
            && $this->lastSeenAt > 0 && $this->lastSeenAt <= $now && $now - $this->lastSeenAt < 7200
            && hash_equals(hash('sha256', (string) $user->password_hash), $this->passwordFingerprint)
            && ! SessionRevocation::isRevoked($this->sessionId);
    }

    public function recent(): bool
    {
        return $this->passwordConfirmedAt > 0 && $this->passwordConfirmedAt <= now()->timestamp && now()->timestamp - $this->passwordConfirmedAt < 900;
    }

    public function factor(User $user): bool
    {
        return $user->hasEnabledTwoFactorAuthentication() && hash_equals(SessionAuthentication::factorFingerprint($user), $this->factorProof);
    }

    public function administrator(User $user): bool
    {
        return $this->current($user) && $user->is_admin && $this->factor($user) && $this->recent();
    }

    public function admitted(User $user): bool
    {
        return $this->current($user) && ((! $user->is_admin && ! $user->hasEnabledTwoFactorAuthentication()) || $this->factor($user));
    }
}
