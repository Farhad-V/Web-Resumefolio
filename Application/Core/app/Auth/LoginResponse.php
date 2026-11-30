<?php

namespace App\Auth;

use Laravel\Fortify\Contracts\LoginResponse as LoginResponseContract;

class LoginResponse implements LoginResponseContract
{
    public function toResponse($request)
    {
        return redirect($request->user()->is_admin && ! $request->user()->hasEnabledTwoFactorAuthentication()
            ? '/security/two-factor' : '/workspace');
    }
}
