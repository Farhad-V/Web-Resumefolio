<?php

namespace App\Http\Controllers;

use App\Services\AccountInvitations;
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
            'password' => ['required', 'string', 'min:15', 'max:128', 'confirmed',
                'not_in:passwordpassword,password123456789,123456789012345,qwertyuiopasdfgh,letmeinletmeinletmein'],
            'email' => ['prohibited'], 'user_id' => ['prohibited'],
            'is_admin' => ['prohibited'], 'state' => ['prohibited'], 'projectforge_entitlement' => ['prohibited'],
        ]);
        $invitations->activate($data['token'], $data['password']);
        $request->session()->regenerate();

        return to_route('activation.create')->with('status', 'Your account is activated. Sign-in will be available when account access setup is complete.');
    }
}
