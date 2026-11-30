<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;

class BoundIncomingContent
{
    public function handle(Request $request, Closure $next)
    {
        if ($request->is('account/storage-reservations/*/content')) {
            abort_unless($request->isMethod('PUT'), 405);
            abort_unless(strtolower(trim(explode(';', $request->header('Content-Type', ''))[0])) === 'application/octet-stream', 415);
            abort_unless(in_array(strtolower($request->header('Content-Encoding', 'identity')), ['', 'identity'], true), 415);
            $length = $request->header('Content-Length');
            abort_if($length !== null && (! preg_match('/\A[0-9]{1,12}\z/', $length) || (int) $length > 262144000), 413);
        }

        return $next($request);
    }
}
