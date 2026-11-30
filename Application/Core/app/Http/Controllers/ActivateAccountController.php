<?php

namespace App\Http\Controllers;

use App\Services\AccountInvitations;
use App\Support\AccountPassword;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class ActivateAccountController extends Controller
{
    public function create(): Response
    {
        return Inertia::render('ActivateAccount');
    }

    public function store(Request $request, AccountInvitations $invitations): RedirectResponse
    {
        $data = $request->validate([
            'token' => ['required', 'string', 'regex:/\A[a-f0-9]{64}\z/'],
            'password' => AccountPassword::rules(),
            'email' => ['prohibited'], 'user_id' => ['prohibited'],
            'is_admin' => ['prohibited'], 'state' => ['prohibited'], 'projectforge_entitlement' => ['prohibited'],
        ]);
        $invitations->activate($data['token'], $data['password']);
        $request->session()->regenerate();

        return to_route('login')->with('status', 'Your account is activated. Sign in to continue.');
    }
}
