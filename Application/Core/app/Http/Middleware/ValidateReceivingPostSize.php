<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Middleware\ValidatePostSize;

class ValidateReceivingPostSize extends ValidatePostSize
{
    public function handle($request, Closure $next)
    {
        // BoundIncomingContent runs first; this raw PUT is checked against the
        // fixed outer ceiling and then its locked reservation's actual bytes.
        if ($request->isMethod('PUT') && $request->is('account/storage-reservations/*/content')) {
            return $next($request);
        }

        return parent::handle($request, $next);
    }
}
