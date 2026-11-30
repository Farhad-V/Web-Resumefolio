<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Services\AccountInvitations;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class AccountInvitationController extends Controller
{
    public function create(): Response
    {
        Gate::authorize('invite', User::class);

        return Inertia::render('InviteAccount');
    }

    public function store(Request $request, AccountInvitations $invitations): RedirectResponse
    {
        Gate::authorize('invite', User::class);
        $data = $request->validate([
            'email' => ['required', 'string', 'email:rfc', 'max:254'],
            'is_admin' => ['prohibited'], 'state' => ['prohibited'],
            'projectforge_entitlement' => ['prohibited'], 'user_id' => ['prohibited'],
        ]);
        $invitations->invite($request->user(), $data['email'], (string) $request->session()->get('auth.factor', ''), (int) $request->session()->get('auth.password_confirmed_at', 0), (string) $request->session()->get('auth.password_fingerprint', ''));

        return back()->with('status', 'Invitation queued. Delivery has not yet been confirmed.');
    }
}
