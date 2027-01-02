<?php

namespace App\Http\Controllers;

use App\Auth\SessionContext;
use App\Models\User;
use App\Services\AccountAdministration;
use App\Services\AccountAudit;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Symfony\Component\HttpKernel\Exception\HttpException;

class AccountAdministrationController extends Controller
{
    public function index(Request $request)
    {
        Gate::authorize('manageAccounts', User::class);
        $request->validate(['page' => ['sometimes', 'integer', 'min:1', 'max:100000']]);
        $users = User::query()->orderBy('id')->simplePaginate(20);

        return Inertia::render('AccountAdministration', [
            'accounts' => $users->getCollection()->map(fn ($user) => [
                'id' => $user->getAuthIdentifier(), 'email' => $user->email_normalized,
                'state' => $user->state, 'isAdmin' => $user->is_admin, 'version' => (int) $user->version,
                'self' => $user->getKey() === $request->user()->getKey(),
            ]), 'page' => $users->currentPage(), 'hasMore' => $users->hasMorePages(),
        ]);
    }

    public function change(Request $request, string $userId, string $operation, AccountAdministration $administration, AccountAudit $audit)
    {
        $rules = ['expectedVersion' => ['required', 'integer', 'min:1', 'max:9007199254740991']];
        $field = match ($operation) {
            'state' => 'state', 'administrator' => 'isAdmin', default => null
        };
        if ($field !== null) {
            $rules[$field] = $field === 'state' ? ['required', 'in:active,suspended,disabled'] : ['required', 'boolean:strict'];
        }
        $context = SessionContext::fromRequest($request);
        try {
            $input = $request->validate($rules);
            abort_unless(array_diff(array_keys($request->except('_token', '_method')), array_keys($rules)) === [], 422);
            $administration->change($request->user(), $userId, $operation, $field ? $input[$field] : null, (int) $input['expectedVersion'], $context);
        } catch (ValidationException $exception) {
            $audit->rejected($request->user(), $context, $userId, $operation, 422);

            throw $exception;
        } catch (ModelNotFoundException $exception) {
            $audit->rejected($request->user(), $context, $userId, $operation, 404);

            throw $exception;
        } catch (HttpException $exception) {
            $audit->rejected($request->user(), $context, $userId, $operation, $exception->getStatusCode());
            if ($exception->getStatusCode() !== 409 || $request->expectsJson()) {
                throw $exception;
            }

            return back()->withErrors(['expectedVersion' => 'This account changed. Review its current status before trying again.']);
        }

        if ($operation === 'revoke_sessions' && $userId === $request->user()->getAuthIdentifier()) {
            Auth::logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            return redirect('/login')->with('status', 'Your account sessions were revoked. Sign in again.');
        }

        return redirect('/admin/accounts')->with('status', 'Account authority updated and its sessions revoked.');
    }
}
