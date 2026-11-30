<?php

namespace App\Http\Controllers;

use App\Auth\SessionContext;
use App\Models\User;
use App\Services\SessionRevocation;
use App\Support\DomainUuid;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;

class PrivateAccountController extends Controller
{
    public function show(Request $request, ?string $userId = null)
    {
        $user = $userId === null ? $request->user() : User::query()->whereKey(DomainUuid::bytes($userId))->whereKey($request->user()->getKey())->firstOrFail();
        Gate::authorize('viewPrivate', $user);
        $sessions = DB::table('sessions')->where('user_id', $user->getAuthIdentifier())->orderByDesc('last_activity')->limit(100)->get()->map(fn ($session) => [
            'digest' => hash('sha256', $session->id), 'current' => $session->id === $request->session()->getId(), 'lastSeen' => $session->last_activity,
        ]);

        return Inertia::render('PrivateAccount', ['account' => ['id' => $user->getAuthIdentifier(), 'email' => $user->email_normalized, 'state' => $user->state], 'sessions' => $sessions]);
    }

    public function revoke(Request $request, SessionRevocation $revocations, ?string $digest = null)
    {
        abort_unless($request->except('_token', '_method') === [], 422);
        $ended = $revocations->revoke($request->user(), SessionContext::fromRequest($request), $digest);
        if ($ended) {
            Auth::logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            return redirect('/login')->with('status', 'The selected sessions were revoked. Sign in again.');
        }

        return redirect('/account')->with('status', 'The selected session was revoked.');
    }
}
