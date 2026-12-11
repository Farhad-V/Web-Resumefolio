<?php

use App\Identity\CoreIdentity;
use App\Models\IdentityActor;
use App\Services\RepositoryProvisioning;
use App\Services\RepositoryProvisionReceipts;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;
use Ramsey\Uuid\Uuid;

require __DIR__.'/../../vendor/autoload.php';
$app = require __DIR__.'/../../bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();
if (! $app->environment('testing') || count($argv) < 2 || preg_match('/\A[a-f0-9]{32}\z/', $argv[1]) !== 1) {
    exit(2);
}
$directory = '/tmp/i20-protocol-'.$argv[1];
if (($argv[2] ?? '') === 'cleanup') {
    if (! is_dir($directory) || is_link($directory)) {
        exit(2);
    }
    foreach (glob($directory.'/*') as $path) {
        if (! in_array(basename($path), ['request.json', 'receipt.json', 'result.json'], true) || ! is_file($path) || is_link($path)) {
            exit(2);
        }
    }
    foreach (glob($directory.'/*') as $path) {
        unlink($path);
    }
    rmdir($directory);
    exit;
}
config(['database.connections.mysql.database' => 'projectforge_test',
    'database.connections.mysql.username' => env('TEST_DB_USERNAME'),
    'database.connections.mysql.password' => trim(file_get_contents('/run/secrets/test_password')),
    'app.key' => trim(file_get_contents('/run/secrets/test_key')),
    'identity.issuer' => 'https://core.invalid',
    'repository_provisioning.enabled' => true, 'repository_provisioning.signing_key' => str_repeat('a', 64)]);
DB::purge('mysql');
if (DB::selectOne('SELECT DATABASE() AS name')->name !== 'projectforge_test' || file_exists($directory)) {
    exit(2);
}
mkdir($directory, 0700);
$checks = 0;
$check = static function (bool $valid) use (&$checks): void {
    $checks++;
    if (! $valid) {
        throw new RuntimeException('Protocol fixture assertion failed.');
    }
};
$actorId = null;
$repoId = null;
$ok = false;
$error = null;
DB::beginTransaction();
try {
    $actor = new IdentityActor;
    $actor->id = Uuid::uuid7()->getBytes();
    $actorId = $actor->id;
    $actor->issuer = config('identity.issuer');
    $actor->core_subject = (string) Uuid::uuid7();
    $actor->active = true;
    $actor->save();
    // Authority is deliberately stubbed: this fixture checks protocol/accounting,
    // not receiving SSO or remote account-status behavior.
    $core = new class extends CoreIdentity
    {
        public function accountStatus(string $subject, int $generation): void {}
    };
    $repository = app(RepositoryProvisioning::class)->request($actor, 1, 'protocol-'.$argv[1], 'Protocol fixture', $core)['id'];
    $repoId = Uuid::fromString($repository)->getBytes();
    $service = app(RepositoryProvisionReceipts::class);
    $envelope = $service->begin($actor, 1, $repository, (string) Uuid::uuid7(), (string) Uuid::uuid7(), 900100, $core);
    $check(DB::table('repositories')->where('id', $repoId)->sole()->state === 'provisioning');
    $check(! (bool) DB::table('git_native_stores')->where('repository_id', $repoId)->sole()->enabled);
    file_put_contents($directory.'/request.json', json_encode($envelope, JSON_THROW_ON_ERROR));
    chmod($directory.'/request.json', 0600);
    $deadline = microtime(true) + 60;
    while (! is_file($directory.'/receipt.json') && microtime(true) < $deadline) {
        usleep(100000);
    }
    $check(is_file($directory.'/receipt.json'));
    $receipt = json_decode(file_get_contents($directory.'/receipt.json'), true, flags: JSON_THROW_ON_ERROR);
    $service->finish($receipt);
    $service->finish($receipt);
    $account = DB::table('git_storage_accounts')->where('repository_id', $repoId)->sole();
    $check((int) $account->used_bytes === 32768 && (int) $account->reserved_bytes === 0);
    $check(DB::table('repositories')->where('id', $repoId)->sole()->state === 'provisioning');
    $service->activate($actor, 1, $repository, $core);
    $check(DB::table('repositories')->where('id', $repoId)->sole()->state === 'active');
    $check((bool) DB::table('git_native_stores')->where('repository_id', $repoId)->sole()->enabled);
    $ok = true;
} catch (Throwable $failure) {
    $error = get_class($failure);
} finally {
    DB::rollBack();
}
try {
    $check($actorId !== null && ! DB::table('identity_actors')->where('id', $actorId)->exists());
    $check($repoId !== null && ! DB::table('repositories')->where('id', $repoId)->exists());
} catch (Throwable $failure) {
    $ok = false;
    $error = get_class($failure);
}
file_put_contents($directory.'/result.json', json_encode(['ok' => $ok, 'checks' => $checks, 'errorType' => $error], JSON_THROW_ON_ERROR));
chmod($directory.'/result.json', 0600);
exit($ok ? 0 : 2);
