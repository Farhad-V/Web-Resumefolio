<?php

use Illuminate\Contracts\Console\Kernel;
use Illuminate\Mail\Message;
use Illuminate\Support\Facades\Mail;

try {
    $input = json_decode(stream_get_contents(STDIN), true, flags: JSON_THROW_ON_ERROR);
    if (! is_array($input) || ! is_string($input['key'] ?? null)
        || ! preg_match('/^re_\S+$/D', $input['key'])
        || ($input['sender'] ?? '') !== 'notifications@resumefolio.de'
        || ! is_string($input['recipient'] ?? null)
        || ! filter_var($input['recipient'], FILTER_VALIDATE_EMAIL)
        || ! preg_match('/^[a-f0-9]{32}$/D', $input['run'] ?? '')) {
        throw new RuntimeException('Invalid controlled mail input.');
    }
    require '/app/vendor/autoload.php';
    $app = require '/app/bootstrap/app.php';
    $app->make(Kernel::class)->bootstrap();
    if (! $app->environment('local') || config('database.connections.mysql.host') !== 'core-db'
        || config('mail.default') !== 'smtp' || config('mail.mailers.smtp.host') !== 'core-mail'
        || ! empty(config('mail.mailers.smtp.url'))) {
        throw new RuntimeException('Expected isolated local Core environment.');
    }
    config(['mail.mailers.provider_check' => [
        'transport' => 'smtp', 'scheme' => 'smtps', 'host' => 'smtp.resend.com',
        'port' => 465, 'username' => 'resend', 'password' => $input['key'], 'timeout' => 15,
    ]]);
    foreach (['invitation', 'password-reset'] as $kind) {
        Mail::mailer('provider_check')->raw(
            "Synthetic {$kind} preview {$input['run']}. No account or active link is created.",
            function (Message $message) use ($input, $kind): void {
                $message->from($input['sender'], 'Resumefolio')->to($input['recipient'])
                    ->subject("Resumefolio {$kind} test {$input['run']}");
                $message->getSymfonyMessage()->getHeaders()->addIdHeader('Message-ID', $kind.'.'.$input['run'].'@resumefolio.de');
            });
        echo "SMTP accepted synthetic {$kind} preview. Recipient receipt must be confirmed separately.\n";
    }
    Mail::purge('provider_check');
} catch (Throwable) {
    fwrite(STDERR, "Provider check refused or failed; detailed diagnostics withheld to protect credentials.\n");
    exit(1);
}
