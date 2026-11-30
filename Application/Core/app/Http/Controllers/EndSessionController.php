<?php

namespace App\Http\Controllers;

use App\Services\SessionRevocation;
use Illuminate\Http\Request;
use Laravel\Fortify\Contracts\LogoutResponse;
use Laravel\Fortify\Http\Controllers\AuthenticatedSessionController;

class EndSessionController extends AuthenticatedSessionController
{
    public function destroy(Request $request): LogoutResponse
    {
        app(SessionRevocation::class)->current($request);

        return parent::destroy($request);
    }
}
