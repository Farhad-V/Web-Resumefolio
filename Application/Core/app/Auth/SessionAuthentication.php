<?php

namespace App\Auth;

use App\Models\User;
use Illuminate\Http\Request;

class SessionAuthentication
{
    public static function begin(Request $request, User $user): void
    {
        $request->session()->forget(['auth.factor', 'login']);
        $request->session()->put([
            'auth.started_at' => now()->timestamp,
            'auth.last_seen_at' => now()->timestamp,
            'auth.password_fingerprint' => hash('sha256', $user->password_hash),
        ]);
        $request->session()->passwordConfirmed();
    }

    public static function confirmFactor(Request $request, User $user): void
    {
        $request->session()->put('auth.factor', self::factorFingerprint($user));
    }

    public static function factorFingerprint(User $user): string
    {
        return hash('sha256', $user->getAuthIdentifier().'|'.$user->two_factor_secret);
    }

    public static function hasFactor(Request $request, User $user): bool
    {
        return $user->hasEnabledTwoFactorAuthentication()
            && hash_equals(self::factorFingerprint($user), (string) $request->session()->get('auth.factor', ''));
    }
}
