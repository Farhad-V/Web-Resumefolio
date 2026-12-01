<?php

/** Guarded synthetic bridge for a manually supervised XFS experiment, never CI SSH. */
use App\Services\GitNativeAdmission;
use App\Services\GitRecoveryInventory;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Ramsey\Uuid\Uuid;
use Symfony\Component\HttpKernel\Exception\HttpException;

require __DIR__.'/../../vendor/autoload.php';
$app = require __DIR__.'/../../bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();
if (! $app->environment('testing') || DB::selectOne('SELECT DATABASE() AS name')->name !== 'projectforge_test') {
    exit(2);
}
$input = json_decode(stream_get_contents(STDIN), true, flags: JSON_THROW_ON_ERROR);
if (! Uuid::isValid($input['run'] ?? '')) {
    exit(2);
}
$file = '/tmp/native-broker-'.Uuid::fromString($input['run']).'.json';
if ($input['action'] === 'setup') {
    if (file_exists($file)) {
        exit(2);
    }
    $context = ['actor' => (string) Uuid::uuid7(), 'repo' => $input['repositoryId'], 'operation' => (string) Uuid::uuid7(), 'key' => bin2hex(random_bytes(32)),
        'beforeBytes' => $input['beforeBytes'], 'growthBytes' => $input['growthBytes']];
    $actor = Uuid::fromString($context['actor'])->getBytes();
    $repo = Uuid::fromString($context['repo'])->getBytes();
    DB::table('identity_actors')->insert(['id' => $actor, 'issuer' => 'https://native-fixture.invalid', 'core_subject' => (string) Uuid::uuid7(), 'active' => true]);
    DB::table('repositories')->insert(['id' => $repo, 'owner_id' => $actor, 'display_name' => 'Disposable native broker fixture', 'storage_key' => $input['run'], 'state' => 'active']);
    DB::table('git_native_stores')->insert(['repository_id' => $repo, 'filesystem_uuid' => Uuid::fromString($input['filesystemUuid'])->getBytes(),
        'epoch' => Uuid::fromString($input['epoch'])->getBytes(), 'project_id' => $input['projectId'], 'enabled' => true]);
    file_put_contents($file, Crypt::encryptString(json_encode($context, JSON_THROW_ON_ERROR)));
    chmod($file, 0600);
    config(['git_broker.enabled' => true, 'git_broker.signing_key' => $context['key']]);
    $ticket = app(GitNativeAdmission::class)->issue($context['operation'], $context['repo'], $input['beforeBytes'], $input['growthBytes']);
    echo json_encode(['key' => $context['key'], 'ticket' => $ticket, 'operationId' => $context['operation']], JSON_THROW_ON_ERROR);
    exit;
}
$context = json_decode(Crypt::decryptString(file_get_contents($file)), true, flags: JSON_THROW_ON_ERROR);
config(['git_broker.enabled' => true, 'git_broker.signing_key' => $context['key']]);
if ($input['action'] === 'backup') {
    $context['backup'] = DB::transaction(function () use ($context) {
        DB::table('git_storage_global')->where('id', 1)->lockForUpdate()->sole();
        $repo = Uuid::fromString($context['repo'])->getBytes();
        $queries = [
            'identity_actors' => ['id', Uuid::fromString($context['actor'])->getBytes()],
            'repositories' => ['id', $repo], 'git_native_stores' => ['repository_id', $repo],
            'git_storage_accounts' => ['repository_id', $repo], 'git_storage_operations' => ['repository_id', $repo],
            'git_native_admissions' => ['operation_id', Uuid::fromString($context['operation'])->getBytes()],
        ];
        $rows = [];
        foreach ($queries as $table => [$column, $id]) {
            $rows[$table] = DB::table($table)->where($column, $id)->get()->map(fn ($row) => array_map(
                fn ($value) => is_string($value) ? ['base64' => base64_encode($value)] : $value, (array) $row))->all();
        }

        return ['rows' => $rows, 'inventory' => app(GitRecoveryInventory::class)->inspect($context['repo'])];
    });
    file_put_contents($file, Crypt::encryptString(json_encode($context, JSON_THROW_ON_ERROR)));
    echo json_encode(['inventory' => $context['backup']['inventory']], JSON_THROW_ON_ERROR);
} elseif ($input['action'] === 'restore') {
    $inventory = DB::transaction(function () use ($context) {
        $before = (array) DB::table('git_storage_global')->where('id', 1)->lockForUpdate()->sole();
        $repo = Uuid::fromString($context['repo'])->getBytes();
        // Only this synthetic fixture's rows. Global used/reserved counters are
        // retained throughout the transaction; no temporary credit is granted.
        DB::table('git_native_admissions')->where('operation_id', Uuid::fromString($context['operation'])->getBytes())->delete();
        DB::table('git_storage_operations')->where('repository_id', $repo)->delete();
        DB::table('git_storage_accounts')->where('repository_id', $repo)->delete();
        DB::table('git_native_stores')->where('repository_id', $repo)->delete();
        DB::table('repositories')->where('id', $repo)->delete();
        DB::table('identity_actors')->where('id', Uuid::fromString($context['actor'])->getBytes())->delete();
        foreach ($context['backup']['rows'] as $table => $rows) {
            if (! in_array($table, ['identity_actors', 'repositories', 'git_native_stores', 'git_storage_accounts', 'git_storage_operations', 'git_native_admissions'], true)) {
                throw new RuntimeException('Unexpected fixture table.');
            }
            foreach ($rows as $row) {
                DB::table($table)->insert(array_map(fn ($value) => is_array($value) ? base64_decode($value['base64'], true) : $value, $row));
            }
        }
        $restored = app(GitRecoveryInventory::class)->inspect($context['repo']);
        if ($restored !== $context['backup']['inventory'] || $before !== (array) DB::table('git_storage_global')->where('id', 1)->sole()) {
            throw new RuntimeException('Fixture restore changed its captured inventory or global charge.');
        }

        return $restored;
    });
    echo json_encode(['inventory' => $inventory, 'rowsRestored' => true, 'globalChargeRetained' => true], JSON_THROW_ON_ERROR);
} elseif ($input['action'] === 'hold') {
    $first = app(GitNativeAdmission::class)->finish($input['receipt']);
    $again = app(GitNativeAdmission::class)->finish($input['receipt']);
    $row = DB::table('git_storage_accounts')->where('repository_id', Uuid::fromString($context['repo'])->getBytes())->sole();
    if ($first !== $again || $first['state'] !== 'uncertain' || (int) $row->used_bytes !== $context['beforeBytes'] || (int) $row->reserved_bytes !== $context['growthBytes']) {
        exit(1);
    }
    try {
        app(GitNativeAdmission::class)->issue((string) Uuid::uuid7(), $context['repo'], $context['beforeBytes'], $context['growthBytes']);
        exit(1);
    } catch (HttpException $error) {
        if ($error->getStatusCode() !== 429) {
            exit(1);
        }
    }
    echo json_encode(['reservationRetained' => true, 'retryDenied' => true]);
} elseif ($input['action'] === 'finish') {
    $first = app(GitNativeAdmission::class)->finish($input['receipt']);
    $again = app(GitNativeAdmission::class)->finish($input['receipt']);
    $row = DB::table('git_storage_accounts')->where('repository_id', Uuid::fromString($context['repo'])->getBytes())->sole();
    if ($first !== $again || $first['state'] !== 'settled' || (int) $row->used_bytes !== $input['afterBytes'] || (int) $row->reserved_bytes !== 0 || $row->measurement_kind !== 'allocated') {
        exit(1);
    }
    echo json_encode(['checks' => 5, 'state' => 'settled', 'usedBytes' => (int) $row->used_bytes]);
} elseif ($input['action'] === 'cleanup') {
    DB::transaction(function () use ($context) {
        $repo = Uuid::fromString($context['repo'])->getBytes();
        $global = DB::table('git_storage_global')->where('id', 1)->lockForUpdate()->sole();
        $account = DB::table('git_storage_accounts')->where('repository_id', $repo)->first();
        if ($account) {
            DB::table('git_storage_global')->where('id', 1)->update(['used_bytes' => $global->used_bytes - $account->used_bytes, 'reserved_bytes' => $global->reserved_bytes - $account->reserved_bytes]);
        }
        DB::table('git_native_admissions')->where('operation_id', Uuid::fromString($context['operation'])->getBytes())->delete();
        DB::table('git_storage_operations')->where('repository_id', $repo)->delete();
        DB::table('git_storage_accounts')->where('repository_id', $repo)->delete();
        DB::table('git_native_stores')->where('repository_id', $repo)->delete();
        DB::table('repositories')->where('id', $repo)->delete();
        DB::table('identity_actors')->where('id', Uuid::fromString($context['actor'])->getBytes())->delete();
    });
    unlink($file);
    echo json_encode(['cleaned' => true]);
} else {
    exit(2);
}
