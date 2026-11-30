<?php

namespace App\Services;

use App\Models\User;
use App\Support\IdentityAudit;
use Illuminate\Auth\Events\PasswordReset;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Timebox;
use Illuminate\Validation\ValidationException;
use Laravel\Fortify\Contracts\ResetsUserPasswords;

class PasswordRecovery
{
    public function request(string $email): void
    {
        (new Timebox)->call(fn () => DB::transaction(function () use ($email) {
            $user = User::query()->where('email_normalized', mb_strtolower(trim($email)))->lockForUpdate()->first();
            if ($user && $user->state === 'active') {
                $status = Password::broker('users')->sendResetLink(['email' => $user->email_normalized]);
                if ($status === Password::RESET_LINK_SENT) {
                    IdentityAudit::record('account.recovery_requested', $user);
                }
            }
        }), 300000);
    }

    public function reset(array $input): void
    {
        DB::transaction(function () use ($input) {
            // Lock user before the package token: concurrent requests for the
            // same recipient cannot both validate and consume the reset token.
            $user = User::query()->where('email_normalized', mb_strtolower(trim($input['email'])))->lockForUpdate()->first();
            if (! $user || $user->state !== 'active') {
                $this->deny();
            }
            $record = DB::table('password_reset_tokens')->where('email', $user->email_normalized)->lockForUpdate()->first();
            if (! $record || now()->greaterThanOrEqualTo(Carbon::parse($record->created_at)->addMinutes(30))) {
                $this->deny();
            }
            $status = Password::broker('users')->reset([...$input, 'email' => $user->email_normalized], function ($account) use ($input) {
                app(ResetsUserPasswords::class)->reset($account, $input);
                event(new PasswordReset($account));
            });
            if ($status !== Password::PASSWORD_RESET) {
                $this->deny();
            }
        });
    }

    private function deny(): never
    {
        throw ValidationException::withMessages(['token' => 'This recovery link is unavailable. Request a new link.']);
    }
}
