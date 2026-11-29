<?php

use Illuminate\Contracts\Console\Kernel;
use Illuminate\Mail\Message;
use Illuminate\Support\Facades\Mail;
use Symfony\Component\Mailer\Exception\TransportExceptionInterface;

require '/app/vendor/autoload.php';
$app = require '/app/bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();
$scenario = $argv[1] ?? 'retry';
if (! in_array($scenario, ['retry', 'unknown'], true)) {
    throw new RuntimeException('Unknown local SMTP scenario.');
}
$lostAck = $scenario === 'unknown';
$smtp = config('mail.mailers.smtp');
if (! $app->environment('local') || config('database.connections.mysql.host') !== 'core-db'
    || config('mail.default') !== 'smtp' || $smtp['host'] !== 'core-mail'
    || (int) $smtp['port'] !== 1025 || ! empty($smtp['url'])
    || ! empty($smtp['username']) || ! empty($smtp['password'])) {
    throw new RuntimeException('Retry check requires the local Core capture environment.');
}
if (! function_exists('pcntl_fork') || ! function_exists('posix_kill')) {
    throw new RuntimeException('Retry fixture requires the verified Linux CLI runtime.');
}
$server = stream_socket_server('tcp://127.0.0.1:0', $number, $error);
$channel = stream_socket_pair(STREAM_PF_UNIX, STREAM_SOCK_STREAM, STREAM_IPPROTO_IP);
if (! $server || ! $channel) {
    throw new RuntimeException('Cannot create loopback-only SMTP fixture.');
}
$port = (int) substr(strrchr(stream_socket_get_name($server, false), ':'), 1);
$run = bin2hex(random_bytes(16));
$pid = pcntl_fork();
if ($pid === -1) {
    throw new RuntimeException('Cannot start owned SMTP fixture process.');
}
if ($pid === 0) {
    fclose($channel[0]);
    $attempts = 0;
    $accepted = [];
    try {
        while ($attempts < ($lostAck ? 1 : 2)) {
            $client = stream_socket_accept($server, 5);
            if (! $client) {
                throw new RuntimeException('Fixture accept timed out.');
            }
            stream_set_timeout($client, 5);
            fwrite($client, "220 local.test synthetic SMTP\r\n");
            while (($line = fgets($client)) !== false) {
                $command = strtoupper(strtok(trim($line), ' '));
                if ($command === 'EHLO' || $command === 'HELO') {
                    fwrite($client, "250 local.test\r\n");
                } elseif ($command === 'MAIL') {
                    $attempts++;
                    fwrite($client, ! $lostAck && $attempts === 1 ? "451 4.7.0 Synthetic temporary rate limit\r\n" : "250 OK\r\n");
                } elseif ($command === 'DATA') {
                    fwrite($client, "354 End with dot\r\n");
                    $data = '';
                    while (($part = fgets($client)) !== false && rtrim($part, "\r\n") !== '.') {
                        $data .= $part;
                    }
                    $accepted[] = $data;
                    if ($lostAck) {
                        break; // Stored by receiver; final acknowledgement is deliberately lost.
                    }
                    fwrite($client, "250 Accepted locally\r\n");
                } elseif ($command === 'QUIT') {
                    fwrite($client, "221 Bye\r\n");
                    break;
                } else {
                    fwrite($client, "250 OK\r\n");
                }
            }
            fclose($client);
        }
        if ($lostAck) {
            $unexpected = @stream_socket_accept($server, 1);
            if ($unexpected) {
                fclose($unexpected);
                throw new RuntimeException('Uncertain delivery was automatically retried.');
            }
        }
        fwrite($channel[1], json_encode(['attempts' => $attempts, 'accepted' => $accepted]));
        exit(0);
    } catch (Throwable) {
        exit(1);
    }
}
fclose($channel[1]);
fclose($server);
stream_set_timeout($channel[0], 10);
config(['mail.mailers.retry_probe' => ['transport' => 'smtp', 'scheme' => 'smtp', 'host' => '127.0.0.1', 'port' => $port, 'timeout' => 3]]);
$send = function () use ($run): void {
    Mail::mailer('retry_probe')->raw("Synthetic retry {$run}", function (Message $message) use ($run): void {
        $message->to('capture@local.test')->subject("Retry {$run}");
        $message->getSymfonyMessage()->getHeaders()->addIdHeader('Message-ID', $run.'@local.test');
    });
};
try {
    $rejected = false;
    try {
        $send();
    } catch (TransportExceptionInterface $exception) {
        $rejected = $lostAck || (int) $exception->getCode() === 451;
    }
    if (! $rejected) {
        throw new RuntimeException('Expected SMTP failure/unknown outcome was not surfaced.');
    }
    Mail::purge('retry_probe');
    if (! $lostAck) {
        $send();
        Mail::purge('retry_probe');
    }
    $result = json_decode(stream_get_contents($channel[0]), true, flags: JSON_THROW_ON_ERROR);
    if ($result['attempts'] !== ($lostAck ? 1 : 2) || count($result['accepted']) !== 1
        || ! str_contains($result['accepted'][0], 'Message-ID: <'.$run.'@local.test>')
        || ! str_contains($result['accepted'][0], 'capture@local.test')) {
        throw new RuntimeException('Retry did not produce exactly one accepted synthetic message.');
    }
    echo $lostAck
        ? "Lost SMTP acknowledgement surfaced as unknown; no automatic resend; receiver fixture contains one message.\n"
        : "Local SMTP 451 surfaced; explicit retry accepted exactly one synthetic message with the same Message-ID.\n";
} finally {
    fclose($channel[0]);
    if (pcntl_waitpid($pid, $status, WNOHANG) === 0) {
        posix_kill($pid, SIGTERM);
        pcntl_waitpid($pid, $status);
    }
}
