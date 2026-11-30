<?php

namespace App\Jobs;

use Illuminate\Contracts\Queue\ShouldBeEncrypted;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Ramsey\Uuid\Uuid;

class SendAccountInvitation implements ShouldBeEncrypted, ShouldQueue
{
    use Queueable;

    // Do not automatically replay an uncertain SMTP send. Failed job stays encrypted.
    public int $tries = 1;

    public function __construct(public string $invitationId, private string $token) {}

    public function handle(): void
    {
        $invitation = DB::table('invitations')->join('users', 'users.id', '=', 'invitations.user_id')
            ->where('invitations.id', Uuid::fromString($this->invitationId)->getBytes())
            ->whereNull('consumed_at')->where('expires_at', '>', now())->where('state', 'invited')->first();
        if (! $invitation) {
            return;
        }
        $url = rtrim(config('app.url'), '/').'/activate#'.$this->token;
        Mail::raw("You have been invited to Resumefolio Core.\n\nActivate your account: ".$url."\n\nThis invitation expires 72 hours after issue and can be used once. If you did not expect it, ignore this message.", function ($message) use ($invitation) {
            $message->to($invitation->email_normalized)->subject('Activate your Resumefolio account');
        });
    }
}
