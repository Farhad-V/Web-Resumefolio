<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Symfony\Component\HttpFoundation\Response;

class LoginThrottle
{
    public function handle(Request $request, Closure $next): Response
    {
        $account = self::accountKey($request);
        $ip = 'login.ip.'.hash('sha256', (string) $request->ip());
        if (RateLimiter::tooManyAttempts($account, 5) || RateLimiter::tooManyAttempts($ip, 30)) {
            return response('Too many attempts. Try again later or request account recovery.', 429)
                ->header('Retry-After', (string) max(RateLimiter::availableIn($account), RateLimiter::availableIn($ip)));
        }
        $response = $next($request);
        if ($request->user()) {
            RateLimiter::clear($account);
        }

        return $response;
    }

    public static function recordFailure(Request $request): void
    {
        RateLimiter::hit(self::accountKey($request), 900);
        RateLimiter::hit('login.ip.'.hash('sha256', (string) $request->ip()), 900);
    }

    private static function accountKey(Request $request): string
    {
        $email = $request->input('email');

        return 'login.account.'.hash('sha256', is_string($email) ? mb_strtolower(trim($email)) : '');
    }
}
