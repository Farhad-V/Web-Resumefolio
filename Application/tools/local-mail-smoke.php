<?php

use Illuminate\Contracts\Console\Kernel;
use Illuminate\Mail\Message;
use Illuminate\Support\Facades\Mail;
use Symfony\Component\Mailer\Exception\TransportExceptionInterface;

require '/app/vendor/autoload.php';
$app = require '/app/bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();
$run = $argv[1] ?? '';
$hosts = ['core-db' => 'core-mail', 'forge-db' => 'forge-mail'];
$host = $hosts[config('database.connections.mysql.host')] ?? null;
$smtp = config('mail.mailers.smtp');
if (! preg_match('/^[a-f0-9]{32}$/', $run) || ! $app->environment('local')
    || config('mail.default') !== 'smtp' || ! $host || $smtp['host'] !== $host
    || (int) $smtp['port'] !== 1025 || $smtp['scheme'] !== 'smtp'
    || ! empty($smtp['url']) || ! empty($smtp['username']) || ! empty($smtp['password'])
    || ! str_ends_with(config('mail.from.address'), '@local.test')) {
    fwrite(STDERR, "Refusing mail outside the local capture configuration.\n");
    exit(1);
}
foreach (['invitation', 'recovery'] as $kind) {
    Mail::raw("Synthetic {$kind} preview: {$run}. No account or live link is created.",
        function (Message $message) use ($run, $kind): void {
            $message->to('capture@local.test')->subject("Local {$kind} {$run}");
        });
}
// Verify a closed local SMTP port surfaces a transport failure, without remote traffic.
config(['mail.mailers.local_failure' => ['transport' => 'smtp', 'scheme' => 'smtp', 'host' => $host, 'port' => 1, 'timeout' => 2]]);
try {
    Mail::mailer('local_failure')->raw('Synthetic failure probe',
        fn (Message $message) => $message->to('capture@local.test')->subject("Failure {$run}"));
    fwrite(STDERR, "Expected local SMTP connection failure was not observed.\n");
    exit(1);
} catch (TransportExceptionInterface) {
    echo "Local SMTP capture accepted two previews; expected connection failure surfaced.\n";
}
