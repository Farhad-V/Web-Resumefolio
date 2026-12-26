<?php

namespace App\Auth;

use App\Identity\LocalIdentity;
use Inertia\Inertia;
use Laravel\Fortify\Contracts\LoginResponse as LoginResponseContract;

class LoginResponse implements LoginResponseContract
{
    public function toResponse($request)
    {
        if ($request->user()->is_admin && ! $request->user()->hasEnabledTwoFactorAuthentication()) {
            return redirect('/security/two-factor');
        }
        // Never honor arbitrary intended URLs. Resume only the exact local
        // authorization route; its controller independently validates PKCE/client.
        $intended = LocalIdentity::enabled() ? $request->session()->pull('url.intended') : null;
        if (is_string($intended)
            && str_starts_with($intended, LocalIdentity::CORE.'/identity/authorize?')
            && ! preg_match('/[\x00-\x20\x7f]/', $intended) && ! str_contains($intended, '#')) {
            // Inertia login must become a top-level navigation before the
            // cross-origin callback, not an XHR following OAuth redirects.
            return Inertia::location($intended);
        }

        return redirect('/workspace');
    }
}
