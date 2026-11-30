<?php

namespace App\Services;

use App\Models\User;
use App\Support\IdentityAudit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Laravel\Fortify\Contracts\TwoFactorAuthenticationProvider;
use Laravel\Fortify\Fortify;
use Ramsey\Uuid\Uuid;

class SecondFactorChallenge
{
    public function verify(Request $request, array $input): User
    {
        return DB::transaction(function () use ($request, $input) {
            $id = $request->session()->get('login.id');
            $started = (int) $request->session()->get('login.started_at', 0);
            $user = is_string($id) && Uuid::isValid($id) ? User::query()->whereKey(Uuid::fromString($id)->getBytes())->lockForUpdate()->first() : null;
            if (! $user || $user->state !== 'active' || ! $user->hasEnabledTwoFactorAuthentication()
                || (int) $request->session()->get('login.generation', 0) !== (int) $user->session_generation
                || SessionRevocation::isRevoked($request->session()->getId())
                || $started > now()->timestamp || now()->timestamp - $started >= 300
                || ! hash_equals(hash('sha256', $user->password_hash), (string) $request->session()->get('login.password_fingerprint', ''))) {
                $request->session()->forget('login');
                $this->deny();
            }
            if (! empty($input['recovery_code'])) {
                $code = collect($user->recoveryCodes())->first(fn ($code) => hash_equals($code, $input['recovery_code']));
                if (! $code) {
                    $this->deny();
                }
                $user->replaceRecoveryCode($code);
            } elseif (! app(TwoFactorAuthenticationProvider::class)->verify(Fortify::currentEncrypter()->decrypt($user->two_factor_secret), $input['code'] ?? '')) {
                $this->deny();
            }
            IdentityAudit::record('account.factor_verified', $user);

            return $user;
        });
    }

    private function deny(): never
    {
        throw ValidationException::withMessages(['code' => 'The code or sign-in context is invalid. Sign in again if it has expired.']);
    }
}
