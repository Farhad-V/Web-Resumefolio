<?php

namespace App\Providers;

use App\Actions\ResetAccountPassword;
use App\Auth\LoginResponse;
use App\Auth\SessionAuthentication;
use App\Http\Middleware\LoginThrottle;
use App\Http\Requests\LoginRequest;
use App\Models\User;
use Illuminate\Auth\Events\Login;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Inertia\Inertia;
use Laravel\Fortify\Events\TwoFactorAuthenticationChallenged;
use Laravel\Fortify\Fortify;

class FortifyServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        // Register only the reviewed receiving routes, with no signup,
        // remember-me, passkey, role-assignment or repeatable recovery-code GET.
        Fortify::ignoreRoutes();
        $this->app->bind(\Laravel\Fortify\Http\Requests\LoginRequest::class, LoginRequest::class);
        $this->app->singleton(\Laravel\Fortify\Contracts\LoginResponse::class, LoginResponse::class);
    }

    public function boot(): void
    {
        Fortify::resetUserPasswordsUsing(ResetAccountPassword::class);
        Fortify::loginView(fn () => Inertia::render('AuthForm', ['mode' => 'login']));
        Fortify::authenticateUsing(function (Request $request) {
            return DB::transaction(function () use ($request) {
                $user = User::query()->where('email_normalized', mb_strtolower(trim($request->string('email')->toString())))->lockForUpdate()->first();
                if (! $user || $user->state !== 'active' || ! $user->password_hash || ! Hash::check($request->input('password'), $user->password_hash)) {
                    LoginThrottle::recordFailure($request);

                    return null;
                }
                Auth::createUserProvider('users')->rehashPasswordIfRequired($user, ['password' => $request->input('password')]);

                return $user;
            });
        });
        Event::listen(Login::class, function (Login $event) {
            if ($event->user instanceof User && request()->hasSession()) {
                SessionAuthentication::begin(request(), $event->user);
                RateLimiter::clear('login.account.'.hash('sha256', $event->user->email_normalized));
            }
        });
        Event::listen(TwoFactorAuthenticationChallenged::class, function (TwoFactorAuthenticationChallenged $event) {
            request()->session()->regenerate();
            request()->session()->put([
                'login.id' => $event->user->getAuthIdentifier(),
                'login.started_at' => now()->timestamp,
                'login.generation' => (int) $event->user->session_generation,
                'login.password_fingerprint' => hash('sha256', $event->user->password_hash),
            ]);
        });
        RateLimiter::for('two-factor', fn (Request $request) => [
            Limit::perMinutes(15, 5)->by('factor.'.hash('sha256', (string) $request->session()->get('login.id', $request->user()?->getAuthIdentifier() ?? ''))),
            Limit::perMinutes(15, 30)->by('factor.ip.'.$request->ip()),
        ]);
        RateLimiter::for('recovery', fn (Request $request) => [
            Limit::perMinutes(15, 5)->by('recovery.'.hash('sha256', mb_strtolower(is_string($request->input('email')) ? trim($request->input('email')) : ''))),
            Limit::perMinutes(15, 30)->by('recovery.ip.'.$request->ip()),
        ]);
    }
}
