<?php

namespace App\Http\Controllers;

use App\Auth\SessionAuthentication;
use App\Models\User;
use App\Services\SecondFactorChallenge;
use App\Support\IdentityAudit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Laravel\Fortify\Actions\ConfirmTwoFactorAuthentication;
use Laravel\Fortify\Actions\EnableTwoFactorAuthentication;
use Laravel\Fortify\Actions\GenerateNewRecoveryCodes;
use Laravel\Fortify\Contracts\LoginResponse;
use Laravel\Fortify\Fortify;

class SecondFactorController extends Controller
{
    public function challenge(Request $request)
    {
        if (! $request->session()->has('login.id') || now()->timestamp - (int) $request->session()->get('login.started_at', 0) >= 300) {
            return redirect('/login');
        }

        return Inertia::render('AuthForm', ['mode' => 'challenge']);
    }

    public function verify(Request $request, SecondFactorChallenge $challenge)
    {
        $input = $request->validate([
            'code' => ['required_without:recovery_code', 'nullable', 'string', 'regex:/\A[0-9]{6}\z/', 'prohibits:recovery_code'],
            'recovery_code' => ['required_without:code', 'nullable', 'string', 'max:64', 'prohibits:code'],
        ]);
        $user = $challenge->verify($request, $input);
        Auth::login($user, false);
        $request->session()->regenerate();
        SessionAuthentication::confirmFactor($request, $user);

        return app(LoginResponse::class);
    }

    public function setup(Request $request)
    {
        $user = $request->user();
        $pending = $user->two_factor_secret && ! $user->hasEnabledTwoFactorAuthentication();

        return Inertia::render('TwoFactorSetup', [
            'enabled' => $user->hasEnabledTwoFactorAuthentication(), 'mandatory' => $user->is_admin,
            'secret' => $pending ? Fortify::currentEncrypter()->decrypt($user->two_factor_secret) : null,
            'qr' => $pending ? $user->twoFactorQrCodeSvg() : null,
        ]);
    }

    public function enable(Request $request)
    {
        DB::transaction(function () use ($request) {
            $user = $this->lockedAccount($request);
            abort_if($user->hasEnabledTwoFactorAuthentication(), 409);
            app(EnableTwoFactorAuthentication::class)($user);
            $user->increment('version');
            IdentityAudit::record('account.factor_setup_started', $user);
        });

        return redirect('/security/two-factor');
    }

    public function confirm(Request $request)
    {
        $input = $request->validate(['code' => ['required', 'string', 'regex:/\A[0-9]{6}\z/']]);
        $codes = DB::transaction(function () use ($request, $input) {
            $user = $this->lockedAccount($request);
            abort_if($user->hasEnabledTwoFactorAuthentication(), 409);
            app(ConfirmTwoFactorAuthentication::class)($user, $input['code']);
            $user->increment('version');
            SessionAuthentication::confirmFactor($request, $user);
            IdentityAudit::record('account.factor_enabled', $user);

            return $user->recoveryCodes();
        });

        // Deliberately JSON: the UI holds this one-time display in component
        // memory, never Inertia props, browser history or flash data.
        return response()->json(['recovery_codes' => $codes]);
    }

    public function regenerate(Request $request)
    {
        $codes = DB::transaction(function () use ($request) {
            $user = $this->lockedAccount($request);
            abort_unless(SessionAuthentication::hasFactor($request, $user), 403);
            app(GenerateNewRecoveryCodes::class)($user);
            $user->increment('version');
            IdentityAudit::record('account.recovery_codes_regenerated', $user);

            return $user->recoveryCodes();
        });

        return response()->json(['recovery_codes' => $codes]);
    }

    public function disable(Request $request)
    {
        DB::transaction(function () use ($request) {
            $user = $this->lockedAccount($request);
            abort_unless(! $user->is_admin && SessionAuthentication::hasFactor($request, $user), 403);
            $user->forceFill(['two_factor_secret' => null, 'two_factor_recovery_codes' => null, 'two_factor_confirmed_at' => null, 'version' => $user->version + 1])->save();
            IdentityAudit::record('account.factor_disabled', $user);
        });
        $request->session()->forget('auth.factor');

        return redirect('/security/two-factor');
    }

    private function lockedAccount(Request $request): User
    {
        $user = User::query()->whereKey($request->user()->getKey())->lockForUpdate()->firstOrFail();
        $confirmed = (int) $request->session()->get('auth.password_confirmed_at', 0);
        abort_unless($user->state === 'active'
            && hash_equals(hash('sha256', $user->password_hash), (string) $request->session()->get('auth.password_fingerprint', ''))
            && $confirmed <= now()->timestamp && now()->timestamp - $confirmed < 900
            && (! $user->hasEnabledTwoFactorAuthentication() || SessionAuthentication::hasFactor($request, $user)), 403);

        return $user;
    }
}
