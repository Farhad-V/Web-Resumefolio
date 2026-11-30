<?php

namespace App\Http\Middleware;

use App\Auth\SessionAuthentication;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

class RequireSecondFactor
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        if ($user->hasEnabledTwoFactorAuthentication() && ! SessionAuthentication::hasFactor($request, $user)) {
            Auth::logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            return redirect('/login');
        }
        if ($user->is_admin && ! $user->hasEnabledTwoFactorAuthentication()
            && ! $request->routeIs('two-factor.setup', 'two-factor.enable', 'two-factor.confirm', 'password.confirm', 'password.confirm.store')) {
            return redirect('/security/two-factor');
        }

        return $next($request);
    }
}
