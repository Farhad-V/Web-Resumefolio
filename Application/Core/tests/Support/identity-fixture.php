<?php

set_exception_handler(function ($e) {
    fwrite(STDERR, 'Core identity fixture failed: '.get_class($e)."\n");
    exit(1);
});
use App\Identity\OAuthClient;
use App\Models\User;
use Firebase\JWT\JWT;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Ramsey\Uuid\Uuid;

require __DIR__.'/../../vendor/autoload.php';
$app = require __DIR__.'/../../bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();
if (! $app->environment('testing') || DB::selectOne('SELECT DATABASE() AS name')->name !== 'resumefolio_core_test') {
    exit(2);
}
$input = json_decode(stream_get_contents(STDIN), true, flags: JSON_THROW_ON_ERROR);
$run = $input['run'] ?? '';
if (! is_string($run) || ! Uuid::isValid($run)) {
    exit(2);
}
$path = '/tmp/identity-spike-'.$run.'.json';
$action = $input['action'] ?? '';
if ($action === 'setup') {
    if (file_exists($path)) {
        exit(2);
    }
    $password = bin2hex(random_bytes(24)).'aA!';
    $users = [];
    DB::transaction(function () use (&$users, $password, $run) {
        foreach ([true, false] as $entitled) {
            $u = User::factory()->create(['email_normalized' => ($entitled ? 'allowed' : 'denied').'-'.$run.'@identity.test', 'password_hash' => Hash::make($password), 'projectforge_entitlement' => $entitled]);
            $users[] = ['id' => $u->getAuthIdentifier(), 'email' => $u->email_normalized];
        }
        (new OAuthClient)->forceFill(['id' => $run, 'name' => 'I38 isolated fixture', 'secret' => null, 'provider' => 'users',
            'redirect_uris' => ['http://identity-forge:8000/identity/callback'], 'grant_types' => ['authorization_code'], 'revoked' => false])->save();
    });
    file_put_contents($path, json_encode(['users' => $users], JSON_THROW_ON_ERROR));
    chmod($path, 0600);
    $now = time();
    $base = ['iss' => 'http://identity-core:8000', 'aud' => 'projectforge-api', 'sub' => $users[0]['id'], 'iat' => $now, 'nbf' => $now, 'exp' => $now + 300,
        'jti' => (string) Uuid::uuid7(), 'scope' => ['identity:inspect'], 'generation' => 1, 'session' => str_repeat('0', 64)];
    $private = file_get_contents('/tmp/identity-actor-private.pem');
    $variants = [];
    foreach (['issuer' => ['iss' => 'https://wrong.invalid'], 'audience' => ['aud' => 'another-api'], 'expired' => ['iat' => $now - 400, 'nbf' => $now - 400, 'exp' => $now - 1],
        'long_lifetime' => ['exp' => $now + 301], 'scope' => ['scope' => ['repository:write']], 'future' => ['iat' => $now + 30, 'nbf' => $now + 30, 'exp' => $now + 300]] as $name => $overrides) {
        $variants[$name] = JWT::encode([...$base, ...$overrides], $private, 'RS256', 'fixture-actor-a');
    }
    $missing = $base;
    unset($missing['exp']);
    $variants['missing_exp'] = JWT::encode($missing, $private, 'RS256', 'fixture-actor-a');
    $missing = $base;
    unset($missing['scope']);
    $variants['missing_scope'] = JWT::encode($missing, $private, 'RS256', 'fixture-actor-a');
    $variants['algorithm'] = JWT::encode($base, file_get_contents('/tmp/identity-spike-public.pem'), 'HS256');
    echo json_encode(['run' => $run, 'users' => $users, 'password' => $password, 'variants' => $variants], JSON_THROW_ON_ERROR);
    exit;
}
if (! file_exists($path)) {
    exit(2);
}
$fixture = json_decode(file_get_contents($path), true, flags: JSON_THROW_ON_ERROR);
$ids = array_map(fn ($u) => Uuid::fromString($u['id'])->getBytes(), $fixture['users']);
if (in_array($action, ['reset_limits', 'cleanup'], true)) {
    $prefix = 'identity_core_'.$run.'_';
    DB::table('cache')->whereRaw('LEFT(`key`, ?) = ?', [strlen($prefix), $prefix])->delete();
}
if ($action === 'reset_limits') {
    echo '{}';
    exit;
}
if ($action === 'cleanup') {
    DB::transaction(function () use ($ids, $fixture, $run) {
        $uuids = array_column($fixture['users'], 'id');
        $hashes = DB::table('identity_oauth_tokens')->whereIn('user_id', $uuids)->pluck('session_hash')->all();
        DB::table('identity_oauth_tokens')->whereIn('user_id', $uuids)->delete();
        DB::table('identity_oauth_codes')->whereIn('user_id', $uuids)->delete();
        DB::table('identity_oauth_clients')->where('id', $run)->delete();
        DB::table('sessions')->whereIn('user_id', $uuids)->delete();
        DB::table('sessions')->where('user_agent', 'I38-fixture-'.$run)->delete();
        DB::table('session_revocations')->whereIn('session_hash', array_map('hex2bin', $hashes))->delete();
        DB::table('audit_events')->whereIn('actor_id', $ids)->delete();
        DB::table('profiles')->whereIn('owner_id', $ids)->delete();
        DB::table('users')->whereIn('id', $ids)->delete();
    });
    unlink($path);
    foreach (['/tmp/identity-spike-private.pem', '/tmp/identity-spike-public.pem', '/tmp/identity-spike-status', '/tmp/identity-actor-private.pem', '/tmp/identity-actor-manifest.json'] as $keyFile) {
        if (file_exists($keyFile)) {
            unlink($keyFile);
        }
    }
} elseif ($action === 'entitlement_off' || $action === 'entitlement_on') {
    DB::table('users')->where('id', $ids[0])->update(['projectforge_entitlement' => $action === 'entitlement_on']);
} elseif ($action === 'generation') {
    DB::table('users')->where('id', $ids[0])->increment('session_generation');
} elseif ($action === 'suspend') {
    DB::table('users')->where('id', $ids[0])->update(['state' => 'suspended']);
} elseif ($action === 'activate') {
    DB::table('users')->where('id', $ids[0])->update(['state' => 'active']);
} else {
    exit(2);
}
echo 'ok';
