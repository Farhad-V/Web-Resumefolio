<?php

use App\Auth\SessionAuthentication;
use App\Models\User;
use App\ProjectForge\RepositoryClient;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Http\Request;
use Illuminate\Session\ArraySessionHandler;
use Illuminate\Session\Store;
use Illuminate\Support\Facades\DB;
use Ramsey\Uuid\Uuid;
use Symfony\Component\HttpKernel\Exception\HttpException;

require '/app/vendor/autoload.php';
$app = require '/app/bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

set_exception_handler(function ($error) {
    fwrite(STDERR, 'Core consumer connected test failed: '.get_class($error)."\n");
    exit(1);
});

if (! $app->environment('testing')
    || env('TEST_DB_DATABASE') !== 'resumefolio_core_test') {
    throw new RuntimeException('Unexpected fixture environment.');
}
config([
    'database.connections.mysql.database' => env('TEST_DB_DATABASE'),
    'database.connections.mysql.username' => env('TEST_DB_USERNAME'),
    'database.connections.mysql.password' => trim(file_get_contents('/run/secrets/test_password')),
]);
DB::purge('mysql');
if (DB::selectOne('SELECT DATABASE() AS name')->name !== 'resumefolio_core_test') {
    throw new RuntimeException('Unexpected database.');
}

$input = json_decode(stream_get_contents(STDIN), true, flags: JSON_THROW_ON_ERROR);
$run = $input['run'] ?? '';
if (! is_string($run) || ! Uuid::isValid($run)
    || ! is_array($input['users'] ?? null) || count($input['users']) !== 2) {
    throw new RuntimeException('Invalid fixture input.');
}
$users = [];
foreach ($input['users'] as $index => $expected) {
    $user = User::query()->whereKey(
        Uuid::fromString($expected['id'])->getBytes()
    )->sole();
    if ($user->email_normalized !== ($index ? 'denied-' : 'allowed-').$run.'@identity.test'
        || $user->is_admin) {
        throw new RuntimeException('Unexpected fixture user.');
    }
    $users[] = $user;
}
$certificate = $input['certificate'] ?? '';
if (! is_string($certificate) || strlen($certificate) > 16384
    || ! openssl_x509_read($certificate)) {
    throw new RuntimeException('Invalid fixture certificate.');
}
$ca = tempnam('/tmp', 'i39-consumer-ca-');
if (! is_string($ca)) {
    throw new RuntimeException('Temporary CA unavailable.');
}
file_put_contents($ca, $certificate);
chmod($ca, 0600);
config([
    'forge_api.enabled' => true,
    'forge_api.origin' => 'https://git-server:8443',
    'forge_api.ca_file' => $ca,
]);

$checks = 0;
$must = function (bool $valid, string $label) use (&$checks) {
    if (! $valid) {
        throw new RuntimeException($label);
    }
    $checks++;
};
$requestFor = function (User $user): Request {
    $request = Request::create('/workspace/projectforge');
    $session = new Store('connected-consumer', new ArraySessionHandler(120));
    $session->start();
    $request->setLaravelSession($session);
    $request->setUserResolver(fn () => $user);
    SessionAuthentication::begin($request, $user);

    return $request;
};
$denied = function (callable $call, int $status) use ($must) {
    try {
        $call();
    } catch (HttpException $error) {
        $must($error->getStatusCode() === $status, 'Expected denial status');

        return;
    }
    throw new RuntimeException('Denied operation unexpectedly succeeded.');
};

$client = app(RepositoryClient::class);
$request = $requestFor($users[0]);
$revocation = hash('sha256', $request->session()->getId(), true);
$otherEntitlement = (bool) $users[1]->projectforge_entitlement;
try {
    $page = $client->repositories($request, 1);
    $must(count($page['data']) === 1, 'Real Forge repository page');
    $must($page['data'][0]['id'] === '11111111-1111-4111-8111-111111111138', 'Owned repository only');
    $must($page['nextCursor'] === null, 'No invented continuation');
    $must(array_keys($page['data'][0]) === ['id', 'displayName'], 'Only permitted summary fields');

    $denied(fn () => $client->repositories($requestFor($users[1])), 403);
    DB::table('users')->where('id', $users[1]->id)->update(['projectforge_entitlement' => true]);
    $other = $client->repositories($requestFor($users[1]), 1);
    $must(count($other['data']) === 1, 'Second actor receives own page');
    $must($other['data'][0]['id'] === '22222222-2222-4222-8222-222222222238', 'No cross-user repository disclosure');

    $repository = '11111111-1111-4111-8111-111111111138';
    $revision = $input['revision'] ?? '';
    $must(is_string($revision) && preg_match('/\A[a-f0-9]{40}\z/', $revision) === 1, 'Observed immutable revision');
    $root = $client->files($request, $repository, $revision);
    $must($root['data']['kind'] === 'directory', 'Real directory metadata');
    foreach ($root['data']['entries'] as $entry) {
        $must($entry['text'] === null && $entry['contentState'] === 'metadata_only', 'Directory does not inline content');
    }
    $preview = $client->files($request, $repository, $revision, 'README.txt');
    $must($preview['data']['entries'][0]['text'] === "I38 synthetic native Git fixture\nfast-forward\n", 'Exact real Git preview');
    $first = $client->history($request, $repository, $revision, 1);
    $must($first['data']['commits'][0]['id'] === $revision, 'History begins at requested revision');
    $must(is_string($first['nextCursor']), 'Real history continuation');
    $second = $client->history($request, $repository, $revision, 1, $first['nextCursor']);
    $must($second['data']['commits'][0]['id'] !== $revision, 'Continuation does not repeat first commit');
    $denied(fn () => $client->files($request, $repository, $revision, '../private'), 422);
    $denied(fn () => $client->history($request, $repository, str_repeat('b', 40), 1, $first['nextCursor']), 422);
    $denied(fn () => $client->files($requestFor($users[1]), $repository, $revision), 404);
    $denied(fn () => $client->history($requestFor($users[1]), $repository, $revision, 1, $first['nextCursor']), 404);

    DB::table('session_revocations')->insert([
        'session_hash' => $revocation, 'expires_at' => now()->addHour(),
    ]);
    $denied(fn () => $client->repositories($request), 401);
    $denied(fn () => $client->history($request, $repository, $revision, 1, $first['nextCursor']), 401);
    DB::table('session_revocations')->where('session_hash', $revocation)->delete();

    config(['forge_api.ca_file' => null]);
    $denied(fn () => $client->repositories($request), 503);
    config(['forge_api.ca_file' => $ca, 'forge_api.origin' => 'https://git-server:1']);
    $denied(fn () => $client->repositories($request), 503);
    config(['forge_api.origin' => 'https://git-server:8443']);
    $must($client->repositories($request, 1) === $page, 'Real service usable after failures');
} finally {
    DB::table('session_revocations')->where('session_hash', $revocation)->delete();
    DB::table('users')->where('id', $users[1]->id)->update([
        'projectforge_entitlement' => $otherEntitlement,
    ]);
    unlink($ca);
}
echo json_encode(['checks' => $checks], JSON_THROW_ON_ERROR), PHP_EOL;
