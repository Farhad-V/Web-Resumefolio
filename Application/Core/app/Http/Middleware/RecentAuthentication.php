<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class RecentAuthentication
{
    public function handle(Request $request, Closure $next): Response
    {
        $confirmed = (int) $request->session()->get('auth.password_confirmed_at', 0);
        if ($confirmed > now()->timestamp || now()->timestamp - $confirmed >= 900) {
            return $request->expectsJson()
                ? response()->json(['message' => 'Confirm your password before continuing.'], 423)
                : redirect('/user/confirm-password');
        }

        return $next($request);
    }
}
