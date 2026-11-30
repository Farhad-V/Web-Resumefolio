<?php

namespace App\Http\Controllers;

use App\Services\PasswordRecovery;
use App\Support\AccountPassword;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class PasswordRecoveryController extends Controller
{
    public function request(Request $request, PasswordRecovery $recovery): RedirectResponse
    {
        $input = $request->validate(['email' => ['required', 'string', 'email:rfc', 'max:254']]);
        $recovery->request($input['email']);

        return back()->with('status', 'If this account is eligible, a recovery email will be queued. Delivery has not been confirmed.');
    }

    public function reset(Request $request, PasswordRecovery $recovery): RedirectResponse
    {
        $input = $request->validate([
            'email' => ['required', 'string', 'email:rfc', 'max:254'],
            'token' => ['required', 'string', 'regex:/\A[a-f0-9]{64}\z/'],
            'password' => AccountPassword::rules(), 'password_confirmation' => ['required', 'string'],
        ]);
        $recovery->reset($input);

        return redirect('/login')->with('status', 'Your password was reset. Sign in with your new password and any configured second factor.');
    }
}
