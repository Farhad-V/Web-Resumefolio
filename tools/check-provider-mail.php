<?php

use Illuminate\Contracts\Console\Kernel;
use Illuminate\Mail\Message;
use Illuminate\Support\Facades\Mail;
use Symfony\Component\Mailer\Exception\TransportExceptionInterface;

try {
    $input = json_decode(stream_get_contents(STDIN), true, flags: JSON_THROW_ON_ERROR);
    if (! is_array($input) || ! is_string($input['key'] ?? null)
        || ! preg_match('/^re_\S+$/D', $input['key'])
        || ($input['sender'] ?? '') !== 'notifications@resumefolio.de'
        || ! is_string($input['recipient'] ?? null)
        || ! filter_var($input['recipient'], FILTER_VALIDATE_EMAIL)
        || ! preg_match('/^[a-f0-9]{32}$/D', $input['run'] ?? '')
        || ! in_array($input['scenario'] ?? 'delivery', ['delivery', 'retry'], true)) {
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
    $provider = [
        'transport' => 'smtp', 'scheme' => 'smtps', 'host' => 'smtp.resend.com',
        'port' => 465, 'username' => 'resend', 'password' => $input['key'], 'timeout' => 15,
    ];
    unset($input['key']);
    config(['mail.mailers.provider_check' => $provider]);
    $send = function (string $mailer, string $kind) use ($input): void {
        Mail::mailer($mailer)->raw(
            "Synthetic {$kind} preview {$input['run']}. No account or active link is created.",
            function (Message $message) use ($input, $kind): void {
                $message->from($input['sender'], 'Resumefolio')->to($input['recipient'])
                    ->subject("Resumefolio {$kind} test {$input['run']}");
                $message->getSymfonyMessage()->getHeaders()->addIdHeader('Message-ID', $kind.'.'.$input['run'].'@resumefolio.de');
            });
    };
    if (($input['scenario'] ?? 'delivery') === 'retry') {
        $kind = 'retry-verification';
        config(['mail.mailers.connection_probe' => [
            'transport' => 'smtp', 'scheme' => 'smtp', 'host' => '127.0.0.1', 'port' => 1, 'timeout' => 2,
        ]]);
        $refused = false;
        try {
            $send('connection_probe', $kind);
        } catch (TransportExceptionInterface) {
            $refused = true;
        } finally {
            Mail::purge('connection_probe');
        }
        if (! $refused) {
            throw new RuntimeException('Expected connection failure was not surfaced.');
        }
        echo "Connection failure surfaced; no acceptance recorded.\n";
        config(['mail.mailers.auth_probe' => array_replace($provider, ['password' => 'controlled-invalid-credential'])]);
        $refused = false;
        try {
            $send('auth_probe', $kind);
        } catch (TransportExceptionInterface $exception) {
            $refused = (int) $exception->getCode() === 535;
        } finally {
            Mail::purge('auth_probe');
        }
        if (! $refused) {
            throw new RuntimeException('Expected provider authentication rejection was not surfaced.');
        }
        echo "Resend authentication rejection (535) surfaced; no acceptance recorded.\n";
        $send('provider_check', $kind);
        echo "Valid-credential retry accepted one synthetic preview; reference {$input['run']}.\n";
    } else {
        foreach (['invitation', 'password-reset'] as $kind) {
            $send('provider_check', $kind);
            echo "SMTP accepted synthetic {$kind} preview. Recipient receipt must be confirmed separately.\n";
        }
    }
    Mail::purge('provider_check');
} catch (Throwable) {
    $reference = isset($input['run']) && is_string($input['run']) && preg_match('/^[a-f0-9]{32}$/D', $input['run'])
        ? $input['run'] : 'unavailable';
    fwrite(STDERR, "Provider check incomplete; reference {$reference}. Reconcile provider records before retrying any uncertain send. Diagnostics withheld to protect credentials.\n");
    exit(1);
}
