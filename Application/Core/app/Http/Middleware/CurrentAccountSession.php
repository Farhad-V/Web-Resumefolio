<?php

namespace App\Http\Middleware;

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
        $started = (int) $request->session()->get('auth.started_at', 0);
        $lastSeen = (int) $request->session()->get('auth.last_seen_at', 0);
        if (! $current || $current->state !== 'active' || $started > now()->timestamp || $lastSeen > now()->timestamp
            || now()->timestamp - $started >= 43200 || now()->timestamp - $lastSeen >= 7200
            || ! hash_equals(hash('sha256', (string) $current->password_hash), (string) $request->session()->get('auth.password_fingerprint', ''))) {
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
