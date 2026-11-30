<?php

namespace App\Jobs;

use App\Models\User;
use Illuminate\Auth\Passwords\PasswordBroker;
use Illuminate\Contracts\Queue\ShouldBeEncrypted;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Password;
use Ramsey\Uuid\Uuid;

class SendPasswordRecovery implements ShouldBeEncrypted, ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public function __construct(public string $userId, private string $token) {}

    public function handle(): void
    {
        /** @var PasswordBroker $broker */
        $broker = Password::broker('users');
        $user = User::query()->find(Uuid::fromString($this->userId)->getBytes());
        if (! $user || $user->state !== 'active' || ! $broker->tokenExists($user, $this->token)) {
            return;
        }
        $url = rtrim(config('app.url'), '/').'/reset-password#'.http_build_query(['token' => $this->token, 'email' => $user->email_normalized]);
        Mail::raw('Reset your Resumefolio password: '.$url."\n\nThis one-use link expires 30 minutes after issue. It does not remove a second factor or restore a disabled account. If you did not request it, ignore this message.", function ($message) use ($user) {
            $message->to($user->email_normalized)->subject('Reset your Resumefolio password');
        });
    }
}
