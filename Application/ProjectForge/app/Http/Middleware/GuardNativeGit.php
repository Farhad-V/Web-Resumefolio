<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;

class GuardNativeGit
{
    public function handle(Request $request, Closure $next)
    {
        if ($request->is('git', 'git/*') || str_contains($request->getPathInfo(), '.git/') || str_ends_with($request->getPathInfo(), '.git')) {
            $length = $request->header('Content-Length');
            abort_if($length !== null && (! preg_match('/\A[0-9]{1,12}\z/', $length) || (int) $length > 67108864), 413, 'Git request exceeds its receiving limit.');
            // No Smart/Dumb HTTP or CGI may run until #38/#39/#20 establish
            // current authority, dedicated OS isolation and bounded pack receipt.
            abort(503, 'Native Git is not enabled.');
        }

        return $next($request);
    }
}
