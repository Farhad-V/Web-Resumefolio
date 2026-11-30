<?php

namespace App\Services;

use App\Auth\SessionContext;
use App\Models\User;
use App\Support\IdentityAudit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class SessionRevocation
{
    public static function isRevoked(string $sessionId): bool
    {
        return $sessionId !== '' && DB::table('session_revocations')->where('session_hash', hash('sha256', $sessionId, true))->where('expires_at', '>', now())->exists();
    }

    private static function mark(string $sessionId): void
    {
        DB::table('session_revocations')->upsert([
            'session_hash' => hash('sha256', $sessionId, true), 'expires_at' => now()->addHours(12)->format('Y-m-d H:i:s.u'),
        ], ['session_hash'], ['expires_at']);
    }

    public function current(Request $request): void
    {
        DB::transaction(function () use ($request) {
            $user = $request->user();
            if ($user) {
                $user = User::query()->whereKey($user->getKey())->lockForUpdate()->first();
            }
            self::mark($request->session()->getId());
            DB::table('sessions')->where('id', $request->session()->getId())->delete();
            if ($user) {
                IdentityAudit::record('account.session_ended', $user);
            }
        });
    }

    public function revoke(User $actor, SessionContext $context, ?string $digest): bool
    {
        return DB::transaction(function () use ($actor, $context, $digest) {
            $user = User::query()->whereKey($actor->getKey())->lockForUpdate()->firstOrFail();
            abort_unless($context->admitted($user) && $context->recent(), 403);
            if ($digest === null) {
                abort_if($user->version >= 9007199254740991 || $user->session_generation >= 9007199254740991, 409);
                $user->forceFill(['session_generation' => $user->session_generation + 1, 'version' => $user->version + 1])->save();
                DB::table('sessions')->where('user_id', $user->getAuthIdentifier())->delete();
                IdentityAudit::record('account.sessions_revoked', $user);

                return true;
            }
            abort_unless(preg_match('/\A[a-f0-9]{64}\z/', $digest), 404);
            $session = DB::table('sessions')->where('user_id', $user->getAuthIdentifier())->whereRaw('SHA2(id, 256) = ?', [$digest])->lockForUpdate()->first();
            abort_unless($session !== null, 404);
            self::mark($session->id);
            DB::table('sessions')->where('id', $session->id)->delete();
            IdentityAudit::record('account.session_revoked', $user);

            return hash_equals($digest, hash('sha256', $context->sessionId));
        });
    }
}
