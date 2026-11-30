<?php

namespace App\Http\Middleware;

use App\Auth\SessionContext;
use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

class CurrentAccountSession
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        $current = $user ? User::query()->find($user->getKey()) : null;
        if (! $current || ! SessionContext::fromRequest($request)->current($current)) {
            Auth::logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            return redirect('/login')->with('status', 'Your session has ended. Sign in again.');
        }
        Auth::setUser($current);
        $request->session()->put('auth.last_seen_at', now()->timestamp);

        return $next($request);
    }
}
