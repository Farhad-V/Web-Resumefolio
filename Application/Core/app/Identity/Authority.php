<?php

namespace App\Identity;

use App\Models\User;
use App\Support\DomainUuid;
use Illuminate\Support\Facades\DB;

class Authority
{
    public static function user(string $subject): User
    {
        return User::query()->whereKey(DomainUuid::bytes($subject))->lockForUpdate()->firstOrFail();
    }

    public static function current(User $user, int $generation, string $sessionHash): bool
    {
        return $user->state === 'active'
            && $generation === $user->session_generation && preg_match('/\A[a-f0-9]{64}\z/', $sessionHash) === 1
            && ! DB::table('session_revocations')->where('session_hash', hex2bin($sessionHash))->where('expires_at', '>', now())->exists();
    }
}
