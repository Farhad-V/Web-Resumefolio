<?php

use App\Models\IdentityActor;
use App\Services\GitAuthority;
use App\Services\GitNativeAdmission;
use GuzzleHttp\Client;
use GuzzleHttp\Cookie\CookieJar;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Psr\Http\Message\ResponseInterface;
use Ramsey\Uuid\Uuid;
use Tests\Support\IdentityFixtureFailure;

require __DIR__.'/../../vendor/autoload.php';
$app = require __DIR__.'/../../bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();
if (! $app->environment('testing') || DB::selectOne('SELECT DATABASE() AS name')->name !== 'projectforge_test') {
    exit(2);
}
$input = json_decode(stream_get_contents(STDIN), true, flags: JSON_THROW_ON_ERROR);
$run = $input['run'] ?? '';
if (! is_string($run) || ! Uuid::isValid($run)) {
    exit(2);
}
$file = '/tmp/identity-journey-'.$run.'.json';
$phase = $input['phase'] ?? '';
$context = file_exists($file) ? json_decode(Crypt::decryptString(file_get_contents($file)), true, flags: JSON_THROW_ON_ERROR) : $input;
$checks = 0;
function must(bool $ok, string $label): void
{
    global $checks;
    $checks++;
    if (! $ok) {
        throw new IdentityFixtureFailure($label);
    }
}
$jar = new CookieJar(false, $context['cookies'] ?? []);
$http = new Client(['cookies' => $jar, 'allow_redirects' => false, 'http_errors' => false, 'connect_timeout' => 2, 'timeout' => 5, 'headers' => ['User-Agent' => 'I38-fixture-'.$run]]);
$core = 'http://identity-core:8000';
$forge = 'http://identity-forge:8000';
function call(string $method, string $url, array $options = []): ResponseInterface
{
    global $http,$jar;
    if (in_array($method, ['POST', 'DELETE'], true)) {
        foreach ($jar->toArray() as $cookie) {
            if ($cookie['Name'] === 'XSRF-TOKEN' && $cookie['Domain'] === parse_url($url, PHP_URL_HOST)) {
                $options['headers']['X-XSRF-TOKEN'] = rawurldecode($cookie['Value']);
            }
        }
    }

    return $http->request($method, $url, $options);
}
function login(int $index = 0): void
{
    global $core,$context;
    call('GET', $core.'/login');
    call('POST', $core.'/logout');
    call('GET', $core.'/login');
    $r = call('POST', $core.'/login', ['headers' => ['Accept' => 'application/json'], 'form_params' => ['email' => $context['users'][$index]['email'], 'password' => $context['password']]]);
    must(in_array($r->getStatusCode(), [200, 204, 302], true), 'Core password login status '.$r->getStatusCode());
}
function flow(): array
{
    global $forge,$core,$context;
    $start = call('GET', $forge.'/identity/start');
    must($start->getStatusCode() === 302, 'Forge SSO start');
    $url = $start->getHeaderLine('Location');
    parse_str(parse_url($url, PHP_URL_QUERY), $query);
    $context['states'][] = hash('sha256', $query['state']);
    must(str_starts_with($url, $core.'/identity/authorize?'), 'Pinned authorize endpoint');
    must(($query['code_challenge_method'] ?? null) === 'S256', 'S256 only');
    $authorized = call('GET', $url);

    return [$authorized, $query];
}
function admitted(): void
{
    global $forge,$core,$context,$jar;
    [$authorized,$query] = flow();
    must($authorized->getStatusCode() === 302, 'Core authorized real UUID');
    $callback = $authorized->getHeaderLine('Location');
    must(str_starts_with($callback, $forge.'/identity/callback?'), 'Pinned callback');
    $binding = DB::table('identity_attempts')->where('state_hash', hash('sha256', $query['state'], true))->sole()->binding_hash;
    $r = call('GET', $callback);
    must($r->getStatusCode() === 302, 'Callback exchanged real code');
    must($r->getHeaderLine('Location') === $forge.'/workspace', 'Callback enters product workspace');
    $workspace = call('GET', $forge.'/workspace');
    must($workspace->getStatusCode() === 200, 'Product workspace checks real Core authority');
    must(str_contains((string) $workspace->getBody(), 'Workspace') && ! str_contains((string) $workspace->getBody(), 'access_token'), 'Workspace renders without browser bearer');
    $session = call('GET', $forge.'/identity/session');
    must($session->getStatusCode() === 200, 'Forge session admitted');
    $data = json_decode((string) $session->getBody(), true, flags: JSON_THROW_ON_ERROR);
    must(($data['data']['userId'] ?? null) === $context['users'][0]['id'], 'Immutable Core subject only');
    must(! str_contains((string) $session->getBody(), 'access_token'), 'No OAuth token in response');
    $row = DB::table('identity_sessions')->where('actor_id', Uuid::fromString($data['data']['actorId'])->getBytes())->orderByDesc('expires_at')->first();
    must(! hash_equals($binding, $row->session_hash), 'Callback regenerates native session identity');
    $access = Crypt::decryptString($row->access_token);
    must($row->access_token !== $access, 'OAuth access encrypted in Forge store');
    must(call('GET', $forge.'/api/identity', ['headers' => ['Authorization' => 'Bearer '.$access]])->getStatusCode() === 401, 'Core OAuth token is not an actor JWT');
    must(call('GET', $core.'/api/identity/user-info?userId='.$context['users'][1]['id'], ['headers' => ['Authorization' => 'Bearer '.$access]])->getStatusCode() === 422, 'User-info rejects a caller-selected subject');
    must(call('POST', $core.'/api/identity/actor-token', ['headers' => ['Authorization' => 'Bearer '.$access], 'json' => ['scope' => 'repository:write']])->getStatusCode() === 422, 'Core cannot mint an unselected actor scope');
    must(call('GET', $core.'/api/identity/user-info', ['headers' => ['Authorization' => 'Bearer '.config('identity.status_secret')]])->getStatusCode() === 401, 'Status credential grants no user-info access');
    $actor = call('POST', $core.'/api/identity/actor-token', ['headers' => ['Authorization' => 'Bearer '.$access], 'json' => ['scope' => 'identity:inspect']]);
    must($actor->getStatusCode() === 200, 'Core actor JWT issued');
    $context['jwt'] = json_decode((string) $actor->getBody(), true, flags: JSON_THROW_ON_ERROR)['token'];
    $context['callback'] = $callback;
    $api = call('GET', $forge.'/api/identity', ['headers' => ['Authorization' => 'Bearer '.$context['jwt'], 'X-Core-User' => $context['users'][1]['id']]]);
    must($api->getStatusCode() === 200, 'Actor API with current Core status');
    must(json_decode((string) $api->getBody(), true)['data']['userId'] === $context['users'][0]['id'], 'API subject not header override');
    $read = call('POST', $core.'/api/identity/actor-token', ['headers' => ['Authorization' => 'Bearer '.$access], 'json' => ['scope' => 'repository:read']]);
    must($read->getStatusCode() === 200, 'Core mints narrow repository-read JWT');
    $context['read_jwt'] = json_decode((string) $read->getBody(), true, flags: JSON_THROW_ON_ERROR)['token'];
    $repositories = call('GET', $forge.'/api/v1/repositories?limit=1', ['headers' => ['Authorization' => 'Bearer '.$context['read_jwt']]]);
    must($repositories->getStatusCode() === 200, 'Repository API checks real Core authority');
    $page = json_decode((string) $repositories->getBody(), true, flags: JSON_THROW_ON_ERROR);
    must(array_keys($page) === ['data', 'nextCursor'] && is_array($page['data']) && count($page['data']) <= 1, 'Bounded repository page envelope');
    must(call('GET', $forge.'/api/v1/repositories', ['headers' => ['Authorization' => 'Bearer '.$context['jwt']]])->getStatusCode() === 403, 'Identity inspection is not repository-read scope');
    must(call('GET', $forge.'/api/identity', ['headers' => ['Authorization' => 'Bearer '.$context['read_jwt']]])->getStatusCode() === 403, 'Repository read is not identity inspection');
    must(call('GET', $forge.'/api/v1/repositories', ['headers' => ['Authorization' => 'Bearer '.config('identity.status_secret')]])->getStatusCode() === 401, 'Status service credential grants no repository read');
}
try {
    if ($phase === 'repository_create') {
        require __DIR__.'/repository-create-connected.php';
    } elseif (in_array($phase, ['jwks_before', 'jwks_overlap', 'jwks_retired'], true)) {
        require __DIR__.'/jwks-connected.php';
    } elseif ($phase === 'allowed') {
        call('GET', $core.'/login');
        must($http->post($core.'/login', ['headers' => ['Accept' => 'application/json'], 'form_params' => ['email' => $context['users'][0]['email'], 'password' => $context['password']]])->getStatusCode() === 419, 'Real HTTP CSRF is enforced');
        login();
        admitted();
        $csrf = $http->post($forge.'/identity/logout', ['headers' => ['Accept' => 'application/json']]);
        must($csrf->getStatusCode() === 419, 'Forge web CSRF enforced');
        $problem = json_decode((string) $csrf->getBody(), false, flags: JSON_THROW_ON_ERROR);
        must(($problem->error->code ?? null) === 'forbidden' && $problem->error->fields instanceof stdClass, 'Stable safe identity error envelope');
        must(is_string($problem->correlationId ?? null) && Uuid::isValid($problem->correlationId), 'Server-generated correlation identity');
        foreach ($context['variants'] as $name => $jwt) {
            $r = call('GET', $forge.'/api/identity', ['headers' => ['Authorization' => 'Bearer '.$jwt]]);
            must(in_array($r->getStatusCode(), [401, 403], true), 'Denied JWT '.$name);
        }
        must(call('GET', $forge.'/api/identity', ['headers' => ['Authorization' => 'Bearer '.config('identity.status_secret')]])->getStatusCode() === 401, 'Status credential grants no actor API scope');
        must(call('GET', $forge.'/api/identity')->getStatusCode() === 401, 'Anonymous API denied');
        $wrong = substr($context['jwt'], 0, -5).'aaaaa';
        must(call('GET', $forge.'/api/identity', ['headers' => ['Authorization' => 'Bearer '.$wrong]])->getStatusCode() === 401, 'Forged JWT denied');
        must(call('GET', $context['callback'])->getStatusCode() === 401, 'Callback replay denied');
        must(call('GET', $forge.'/identity/session')->getStatusCode() === 401, 'Failed callback leaves no context');
        admitted();
        foreach (['wrong_state', 'other_browser', 'expired_state', 'wrong_code', 'plain', 'redirect', 'missing_pkce', 'array_pkce'] as $case) {
            if (in_array($case, ['plain', 'redirect', 'missing_pkce', 'array_pkce'], true)) {
                $start = call('GET', $forge.'/identity/start');
                parse_str(parse_url($start->getHeaderLine('Location'), PHP_URL_QUERY), $query);
                $context['states'][] = hash('sha256', $query['state']);
                if ($case === 'plain') {
                    $query['code_challenge_method'] = 'plain';
                }
                if ($case === 'redirect') {
                    $query['redirect_uri'] = 'https://attacker.invalid/callback';
                }
                if ($case === 'missing_pkce') {
                    unset($query['code_challenge']);
                }
                if ($case === 'array_pkce') {
                    $query['code_challenge'] = ['untrusted', 'array'];
                }
                must(call('GET', $core.'/identity/authorize?'.http_build_query($query))->getStatusCode() === 400, 'Receiving denial '.$case);
            } else {
                [$r,$query] = flow();
                must($r->getStatusCode() === 302, 'Negative-case Core code');
                $callback = $r->getHeaderLine('Location');
                if ($case === 'wrong_code') {
                    parse_str(parse_url($callback, PHP_URL_QUERY), $parameters);
                    $parameters['code'] = 'forged';
                    $callback = $forge.'/identity/callback?'.http_build_query($parameters);
                }
                if ($case === 'wrong_state') {
                    parse_str(parse_url($callback, PHP_URL_QUERY), $parameters);
                    $parameters['state'] = str_repeat('z', 40);
                    $callback = $forge.'/identity/callback?'.http_build_query($parameters);
                }
                if ($case === 'expired_state') {
                    DB::table('identity_attempts')->where('state_hash', hash('sha256', $query['state'], true))->update(['expires_at' => now()->subSecond()]);
                }
                $r = $case === 'other_browser' ? (new Client(['http_errors' => false, 'allow_redirects' => false, 'headers' => ['User-Agent' => 'I38-fixture-'.$run]]))->get($callback) : call('GET', $callback);
                must($r->getStatusCode() === 401, 'Callback denial '.$case);
            }
        }
        admitted();
        $oldCookies = $jar->toArray();
        must(call('POST', $forge.'/identity/logout')->getStatusCode() === 204, 'Forge logout');
        $old = new Client(['cookies' => new CookieJar(false, $oldCookies), 'allow_redirects' => false, 'http_errors' => false, 'headers' => ['User-Agent' => 'I38-fixture-'.$run]]);
        must($old->get($forge.'/identity/session')->getStatusCode() === 401, 'Revoked Forge session cannot be restored');
        must($old->get($forge.'/workspace')->getStatusCode() === 401, 'Revoked browser cannot restore product workspace');
        admitted();
    } elseif ($phase === 'reset_limits') {
        $prefix = 'identity_forge_'.$run.'_';
        must(config('cache.prefix') === $prefix, 'Fixture-only limiter prefix');
        DB::table('cache')->whereRaw('LEFT(`key`, ?) = ?', [strlen($prefix), $prefix])->delete();
    } elseif ($phase === 'git_setup') {
        login();
        admitted();
        $actor = IdentityActor::query()->where('issuer', $core)->where('core_subject', $context['users'][0]['id'])->sole();
        $other = new IdentityActor;
        $other->id = Uuid::uuid7()->getBytes();
        $other->issuer = $core;
        $other->core_subject = $context['users'][1]['id'];
        $other->active = true;
        $other->save();
        $context['git'] = ['tokens' => [], 'ids' => [], 'actor' => bin2hex($actor->id)];
        foreach (['11111111-1111-4111-8111-111111111138', '22222222-2222-4222-8222-222222222238'] as $index => $repository) {
            DB::table('repositories')->insert(['id' => Uuid::fromString($repository)->getBytes(), 'owner_id' => $index ? $other->id : $actor->id,
                'display_name' => 'I38 synthetic repository', 'storage_key' => $run.'-'.$repository, 'state' => 'active', 'created_at' => now(), 'updated_at' => now()]);
            DB::table('repository_grants')->insert(['repository_id' => Uuid::fromString($repository)->getBytes(), 'user_id' => $index ? $other->id : $actor->id, 'role' => 'owner']);
        }
        must($http->post($forge.'/identity/git-credentials', ['json' => ['access' => 'write']])->getStatusCode() === 419, 'PAT issuance enforces real CSRF');
        must(call('POST', $forge.'/identity/git-credentials', ['json' => ['access' => 'write', 'userId' => $context['users'][1]['id']]])->getStatusCode() === 422, 'PAT owner cannot be supplied by caller');
        foreach (['read', 'write', 'expired', 'revoked', 'inflight', 'native-revocable'] as $name) {
            $r = call('POST', $forge.'/identity/git-credentials', ['json' => ['access' => $name === 'read' ? 'read' : 'write']]);
            must($r->getStatusCode() === 201, 'PAT issued through actual admitted browser '.$name);
            $data = json_decode((string) $r->getBody(), true, flags: JSON_THROW_ON_ERROR)['data'];
            $context['git']['tokens'][$name] = $data['token'];
            $context['git']['ids'][$name] = $data['id'];
            $row = DB::table('git_credentials')->where('id', Uuid::fromString($data['id'])->getBytes())->sole();
            must(strlen($data['token']) === 64 && hash_equals($row->token_hash, hash('sha256', $data['token'], true)), 'Only PAT digest persisted');
            must(now()->diffInDays($row->expires_at, false) > 89 && now()->diffInDays($row->expires_at, false) <= 90, 'Ninety-day PAT bound');
        }
        DB::table('git_credentials')->where('id', Uuid::fromString($context['git']['ids']['expired'])->getBytes())->update(['expires_at' => now()->subSecond()]);
        must(call('DELETE', $forge.'/identity/git-credentials/'.$context['git']['ids']['revoked'])->getStatusCode() === 204, 'Owner revokes PAT via real receiver');
        $negative = app(GitAuthority::class)->issue($other, 1, 'write');
        $context['git']['tokens']['other'] = $negative['token'];
        must(call('DELETE', $forge.'/identity/git-credentials/'.$negative['id'])->getStatusCode() === 404, 'Cross-user PAT revocation denied');
        must(DB::table('git_credentials')->where('id', Uuid::fromString($negative['id'])->getBytes())->value('revoked_at') === null, 'Cross-user denial leaves credential live');
        $metadataResponse = call('GET', $forge.'/identity/git-credentials', ['headers' => ['Accept' => 'application/json']]);
        must($metadataResponse->getStatusCode() === 200
            && str_contains($metadataResponse->getHeaderLine('Cache-Control'), 'no-store')
            && $metadataResponse->getHeaderLine('Referrer-Policy') === 'no-referrer', 'Owner-local PAT metadata is no-store and no-referrer');
        $metadataBody = (string) $metadataResponse->getBody();
        $metadata = json_decode($metadataBody, true, flags: JSON_THROW_ON_ERROR);
        must(array_keys($metadata) === ['actorId', 'data', 'nextCursor']
            && $metadata['actorId'] === (string) Uuid::fromBytes($actor->id)
            && $metadata['nextCursor'] === null && count($metadata['data']) === count($context['git']['ids']), 'Exact actor-bound credential metadata envelope');
        $actualIds = array_column($metadata['data'], 'id');
        $expectedIds = array_values($context['git']['ids']);
        rsort($expectedIds, SORT_STRING);
        must($actualIds === $expectedIds && in_array($negative['id'], $actualIds, true) === false, 'Own PAT IDs only, descending, never another actor');
        foreach ($context['git']['ids'] as $name => $id) {
            $row = $metadata['data'][array_search($id, $actualIds, true)];
            $expectedStatus = ['expired' => 'expired', 'revoked' => 'revoked'][$name] ?? 'issued';
            must(array_keys($row) === ['id', 'access', 'createdAt', 'expiresAt', 'revokedAt', 'status']
                && $row['access'] === ($name === 'read' ? 'read' : 'write') && $row['status'] === $expectedStatus
                && ($row['revokedAt'] !== null) === ($name === 'revoked'), 'Exact safe PAT metadata and lifecycle state');
        }
        foreach ($context['git']['tokens'] as $token) {
            must(str_contains($metadataBody, $token) === false && str_contains($metadataBody, hash('sha256', $token)) === false, 'PAT plaintext and digest never appear in metadata');
        }
        must(call('GET', $forge.'/identity/git-credentials/'.$context['git']['ids']['write'], ['headers' => ['Accept' => 'application/json']])->getStatusCode() === 405, 'No per-ID PAT reveal receiver');
        $anonymous = new Client(['allow_redirects' => false, 'http_errors' => false, 'headers' => ['Accept' => 'application/json']]);
        must($anonymous->get($forge.'/identity/git-credentials')->getStatusCode() === 401, 'PAT metadata requires receiving browser session');
        must(in_array(call('POST', $core.'/logout')->getStatusCode(), [204, 302], true), 'Browser logout before native PAT journey');
    } elseif (in_array($phase, ['issue_verify', 'issue_denied', 'issue_unavailable'], true)) {
        require __DIR__.'/issue-connected.php';
    } elseif (in_array($phase, ['consumer_ca_setup', 'consumer_ca_cleanup'], true)) {
        $caFile = '/tmp/i39-read-ca.pem';
        must(config('repository_read.ca_file') === $caFile, 'Pinned consumer read CA');
        if ($phase === 'consumer_ca_setup') {
            $certificate = $input['certificate'] ?? '';
            must(is_string($certificate) && strlen($certificate) <= 16384
                && openssl_x509_read($certificate) !== false, 'Valid public fixture CA');
            must(! file_exists($caFile) && ! is_link($caFile), 'No existing consumer read CA');
            must(file_put_contents($caFile, $certificate) === strlen($certificate), 'Install consumer read CA');
            chmod($caFile, 0644);
        } else {
            must(is_file($caFile) && ! is_link($caFile), 'Owned consumer read CA');
            must(unlink($caFile), 'Remove consumer read CA');
        }
    } elseif ($phase === 'read_verify') {
        $revision = $input['revision'] ?? '';
        $certificate = $input['certificate'] ?? '';
        must(is_string($revision) && preg_match('/\A[a-f0-9]{40}\z/', $revision) === 1, 'Observed Git revision supplied');
        must(is_string($certificate) && strlen($certificate) <= 16384 && str_starts_with($certificate, '-----BEGIN CERTIFICATE-----'), 'Fixture public CA supplied');
        must(config('repository_read.enabled') && config('repository_read.url') === 'https://git-server:8443/api/read'
            && config('repository_read.ca_file') === '/tmp/i39-read-ca.pem', 'Read fixture pins TLS endpoint and CA');
        $caFile = '/tmp/i39-read-ca.pem';
        must(! file_exists($caFile) && ! is_link($caFile), 'No existing read fixture CA');
        must(file_put_contents($caFile, $certificate) === strlen($certificate), 'Install public fixture CA');
        chmod($caFile, 0644);
        $repositoryId = '11111111-1111-4111-8111-111111111138';
        $repository = Uuid::fromString($repositoryId)->getBytes();
        $actorId = hex2bin($context['git']['actor']);
        $grant = null;
        try {
            login();
            admitted();
            $read = function (string $operation, array $query = []) use ($forge, $context, $repositoryId, $revision) {
                return call('GET', $forge.'/api/v1/repositories/'.$repositoryId.'/'.$operation.'?'.http_build_query(['revision' => $revision, ...$query]),
                    ['headers' => ['Accept' => 'application/json', 'Authorization' => 'Bearer '.$context['read_jwt']]]);
            };
            $decode = function (ResponseInterface $response) use ($repositoryId, $revision) {
                must($response->getStatusCode() === 200, 'Connected native read status '.$response->getStatusCode());
                $raw = (string) $response->getBody();
                must(strlen($raw) <= 8388608, 'Public serialized read budget');
                must(str_contains($response->getHeaderLine('Cache-Control'), 'no-store'), 'Private read is not cached');
                $page = json_decode($raw, true, flags: JSON_THROW_ON_ERROR);
                must(array_keys($page) === ['data', 'nextCursor'] && $page['data']['repositoryId'] === $repositoryId
                    && $page['data']['revision'] === $revision, 'Connected response resource and revision binding');

                return $page;
            };
            $files = $decode($read('files'));
            must($files['data']['kind'] === 'directory' && $files['data']['path'] === '', 'Native root directory');
            must(in_array('README.txt', array_column($files['data']['entries'], 'name'), true), 'Native tracked README listed');
            $preview = $decode($read('files', ['path' => 'README.txt']));
            $entry = $preview['data']['entries'][0] ?? [];
            must(($entry['contentState'] ?? '') === 'inline' && ($entry['text'] ?? null) === "I38 synthetic native Git fixture\nfast-forward\n", 'Exact independently seeded native text preview');
            $history = $decode($read('history', ['limit' => 1]));
            must(count($history['data']['commits']) === 1 && $history['data']['commits'][0]['id'] === $revision, 'Native history starts at requested commit');
            must(is_string($history['nextCursor']), 'Multi-commit fixture returns continuation');
            $next = $decode($read('history', ['limit' => 1, 'cursor' => $history['nextCursor']]));
            must(count($next['data']['commits']) === 1 && $next['data']['commits'][0]['id'] !== $revision, 'Native history continuation advances');
            must($read('files', ['path' => '../private'])->getStatusCode() === 422, 'Traversal is denied');
            must(call('GET', $forge.'/api/v1/repositories/'.$repositoryId.'/files?revision='.$revision,
                ['headers' => ['Accept' => 'application/json', 'Authorization' => 'Bearer '.$context['jwt']]])->getStatusCode() === 403, 'Wrong actor scope is denied');
            $grant = DB::table('repository_grants')->where('repository_id', $repository)->where('user_id', $actorId)->sole();
            DB::table('repository_grants')->where('repository_id', $repository)->where('user_id', $actorId)->delete();
            must($read('files')->getStatusCode() === 404, 'Revoked grant denies files');
            must($read('history', ['limit' => 1, 'cursor' => $history['nextCursor']])->getStatusCode() === 404, 'Revoked grant denies existing continuation');
            DB::table('repository_grants')->insert((array) $grant);
            $grant = null;
            $decode($read('files'));
        } finally {
            if ($grant !== null) {
                DB::table('repository_grants')->insert((array) $grant);
            }
            DB::table('git_read_cursors')->where('actor_id', $actorId)->delete();
            unlink($caFile);
        }
    } elseif ($phase === 'native_setup') {
        $repository = Uuid::fromString('11111111-1111-4111-8111-111111111138')->getBytes();
        $host = $input['host'] ?? null;
        if ($host !== null) {
            must(($host['filesystemUuid'] ?? null) === 'e80ea97a-36a7-4111-894b-f57e97e2eb63' && ($host['projectId'] ?? null) === 900061
                && Uuid::isValid($host['epoch'] ?? ''), 'Explicit disposable host store identity');
        }
        must(config('git_broker.enabled') && strlen(config('git_broker.signing_key')) === 64, 'Native fixture key configured');
        must(! DB::table('git_storage_accounts')->where('repository_id', $repository)->exists(), 'Native fixture starts without a ledger account');
        DB::table('git_native_stores')->insert(['repository_id' => $repository,
            'filesystem_uuid' => Uuid::fromString($host['filesystemUuid'] ?? '11111111-1111-4111-8111-111111111141')->getBytes(),
            'epoch' => Uuid::fromString($host['epoch'] ?? '22222222-2222-4222-8222-222222222241')->getBytes(), 'project_id' => $host['projectId'] ?? 900041, 'enabled' => true]);
    } elseif ($phase === 'native_export') {
        echo json_encode(['tokens' => $context['git']['tokens'], 'ledgerSecret' => config('git_storage.service_secret'),
            'nativeKey' => config('git_broker.signing_key')], JSON_THROW_ON_ERROR);
        exit;
    } elseif ($phase === 'native_uncertain') {
        $repository = Uuid::fromString('11111111-1111-4111-8111-111111111138')->getBytes();
        $account = DB::table('git_storage_accounts')->where('repository_id', $repository)->sole();
        $global = DB::table('git_storage_global')->where('id', 1)->sole();
        must(DB::table('git_storage_operations')->where('repository_id', $repository)->where('state', 'uncertain')->count() === 1, 'Kernel denial remains uncertain');
        must((int) $account->reserved_bytes === 1024 && (int) $global->reserved_bytes === 1024, 'Denied native reservation remains charged');
        must((int) $account->used_bytes === $input['beforeBytes'], 'Uncertainty does not replace the previous measured charge');
    } elseif ($phase === 'native_receipt') {
        $result = app(GitNativeAdmission::class)->finish($input['receipt']);
        must($result['state'] === 'settled', 'Scoped host reconciliation receipt authenticated');
        must((int) DB::table('git_storage_accounts')->where('repository_id', Uuid::fromString('11111111-1111-4111-8111-111111111138')->getBytes())->value('used_bytes') === $input['bytes'], 'Reconciled allocation matches host');
    } elseif ($phase === 'native_verify') {
        $repository = Uuid::fromString('11111111-1111-4111-8111-111111111138')->getBytes();
        DB::transaction(function () use ($repository, $input) {
            $global = DB::table('git_storage_global')->where('id', 1)->lockForUpdate()->sole();
            $account = DB::table('git_storage_accounts')->where('repository_id', $repository)->sole();
            $operations = DB::table('git_storage_operations')->where('repository_id', $repository)->get();
            must($operations->count() === $input['operations'] && $operations->every(fn ($row) => $row->state === 'settled'), 'Every native transport operation settled');
            must(DB::table('git_native_admissions')->whereIn('operation_id', $operations->pluck('id'))->count() === $input['operations'], 'SQL native bindings retained for each receive');
            must($account->measurement_kind === 'allocated' && (int) $account->used_bytes === $input['bytes'], 'SQL charge matches independent allocated observation');
            must((int) $account->reserved_bytes === 0 && (int) $global->reserved_bytes === 0 && ! $global->blocked, 'No unresolved native transport reservations');
            // End only this completed synthetic suite; no live/uncertain rows.
            DB::table('git_native_admissions')->whereIn('operation_id', $operations->pluck('id'))->delete();
            DB::table('git_storage_operations')->where('repository_id', $repository)->delete();
            DB::table('git_storage_accounts')->where('repository_id', $repository)->delete();
            DB::table('git_native_stores')->where('repository_id', $repository)->delete();
            DB::table('git_storage_global')->where('id', 1)->update(['used_bytes' => $global->used_bytes - $account->used_bytes]);
        });
    } elseif ($phase === 'quota_setup') {
        login();
        admitted();
        $r = call('POST', $forge.'/identity/git-credentials', ['json' => ['access' => 'write']]);
        must($r->getStatusCode() === 201, 'Current-generation quota PAT issued');
        $context['quota_token'] = json_decode((string) $r->getBody(), true, flags: JSON_THROW_ON_ERROR)['data']['token'];
        $payload = ['action' => 'settle', 'operationId' => (string) Uuid::uuid7(), 'expectedVersion' => 1, 'afterBytes' => 0, 'cleanupConfirmed' => true];
        must(call('POST', $forge.'/api/git/storage', ['json' => $payload])->getStatusCode() === 401, 'Browser cannot assert native cleanup');
        must(call('POST', $forge.'/api/git/storage', ['json' => $payload, 'headers' => ['Authorization' => 'Basic '.base64_encode('git:'.$context['quota_token'])]])->getStatusCode() === 401, 'PAT cannot assert native cleanup');
        must(call('POST', $forge.'/api/git/storage', ['json' => $payload, 'headers' => ['X-Git-Ledger-Service' => str_repeat('x', 64)]])->getStatusCode() === 401, 'Wrong broker identity denied');
    } elseif ($phase === 'quota_export') {
        echo json_encode(['tokens' => ['write' => $context['quota_token']], 'ledgerSecret' => config('git_storage.service_secret')], JSON_THROW_ON_ERROR);
        exit;
    } elseif ($phase === 'quota_verify') {
        $repository = Uuid::fromString('11111111-1111-4111-8111-111111111138')->getBytes();
        $account = DB::table('git_storage_accounts')->where('repository_id', $repository)->sole();
        $global = DB::table('git_storage_global')->where('id', 1)->sole();
        if ($input['state'] === 'uncertain') {
            must(DB::table('git_storage_operations')->where('repository_id', $repository)->where('state', 'uncertain')->count() === 1, 'Killed native receive persists SQL uncertainty');
            must((int) $account->reserved_bytes === 4194304 && (int) $global->reserved_bytes === 4194304, 'Global and repository retain identical uncertain charge');
        } else {
            must(DB::table('git_storage_operations')->where('repository_id', $repository)->where('state', 'settled')->count() === 2, 'Killed and retried receive each settled exactly once');
            must((int) $account->used_bytes === $input['bytes'] && (int) $global->used_bytes === $input['bytes'], 'Durable used bytes equal independent native measurement');
            must((int) $account->reserved_bytes === 0 && (int) $global->reserved_bytes === 0 && ! $global->blocked, 'Confirmed cleanup releases reservations without capacity trip');
        }
    } elseif ($phase === 'git_export') {
        echo json_encode(['tokens' => $context['git']['tokens']], JSON_THROW_ON_ERROR);
        exit;
    } elseif ($phase === 'git_control') {
        $change = $input['change'];
        $repository = Uuid::fromString('11111111-1111-4111-8111-111111111138')->getBytes();
        $actor = hex2bin($context['git']['actor']);
        if (array_key_exists('read', $change)) {
            DB::table('repository_grants')->where('repository_id', $repository)->where('user_id', $actor)->delete();
            if ($change['read']) {
                DB::table('repository_grants')->insert(['repository_id' => $repository, 'user_id' => $actor, 'role' => 'owner']);
            }
        } elseif (array_key_exists('write', $change)) {
            DB::table('repository_grants')->where('repository_id', $repository)->where('user_id', $actor)->update(['role' => $change['write'] ? 'owner' : 'reader']);
        } elseif (isset($change['revoke_writer']) || isset($change['revoke_inflight']) || isset($change['revoke_native'])) {
            login();
            admitted();
            $name = isset($change['revoke_native']) ? 'native-revocable' : (isset($change['revoke_inflight']) ? 'inflight' : 'write');
            must(call('DELETE', $forge.'/identity/git-credentials/'.$context['git']['ids'][$name])->getStatusCode() === 204, 'Previously admitted PAT revoked through owner receiver');
        } else {
            throw new IdentityFixtureFailure('Unsupported Git control');
        }
    } elseif ($phase === 'denied') {
        must(call('GET', $forge.'/identity/session')->getStatusCode() === 403, 'Current browser denial');
        must(call('GET', $forge.'/api/identity', ['headers' => ['Authorization' => 'Bearer '.$context['jwt']]])->getStatusCode() === 403, 'Current API denial');
        must(call('GET', $forge.'/api/v1/repositories', ['headers' => ['Authorization' => 'Bearer '.$context['read_jwt']]])->getStatusCode() === 403, 'Current Core denial also blocks repository reads');
    } elseif ($phase === 'readmit') {
        login();
        admitted();
    } elseif ($phase === 'core_logout') {
        must(in_array(call('POST', $core.'/logout')->getStatusCode(), [204, 302], true), 'Core logout');
        must(call('GET', $forge.'/identity/session')->getStatusCode() === 403, 'Core logout denies Forge browser');
        must(call('GET', $forge.'/api/identity', ['headers' => ['Authorization' => 'Bearer '.$context['jwt']]])->getStatusCode() === 403, 'Core logout denies actor JWT');
        must(call('GET', $forge.'/api/v1/repositories', ['headers' => ['Authorization' => 'Bearer '.$context['read_jwt']]])->getStatusCode() === 403, 'Core logout denies repository reads');
    } elseif ($phase === 'unentitled') {
        call('POST', $core.'/logout');
        login(1);
        [$r] = flow();
        must($r->getStatusCode() === 403, 'Unentitled Core identity cannot authorize');
        must(call('GET', $forge.'/identity/session')->getStatusCode() === 401, 'No Forge login from denied flow');
    } elseif ($phase === 'unavailable') {
        $r = call('GET', $forge.'/api/identity', ['headers' => ['Authorization' => 'Bearer '.$context['jwt']]]);
        must($r->getStatusCode() === 503, 'Unavailable status fails closed');
        must(call('GET', $forge.'/api/v1/repositories', ['headers' => ['Authorization' => 'Bearer '.$context['read_jwt']]])->getStatusCode() === 503, 'Unavailable Core blocks repository reads');
        must(call('GET', $forge.'/identity/session')->getStatusCode() === 503, 'Unavailable user-info fails closed');
    } elseif ($phase === 'cleanup') {
        $prefix = 'identity_forge_'.$run.'_';
        DB::table('cache')->whereRaw('LEFT(`key`, ?) = ?', [strlen($prefix), $prefix])->delete();
        DB::table('sessions')->where('user_agent', 'I38-fixture-'.$run)->delete();
        $ids = IdentityActor::query()->where('issuer', $core)->whereIn('core_subject', array_column($context['users'], 'id'))->pluck('id')->all();
        $repos = DB::table('repositories')->whereIn('owner_id', $ids)->pluck('id')->all();
        DB::transaction(function () use ($repos, $ids) {
            must(! DB::table('idempotency_records')->whereIn('actor_id', $ids)->where('state', '!=', 'completed')->exists(),
                'Do not discard pending or uncertain fixture outcomes');
            DB::table('idempotency_records')->whereIn('actor_id', $ids)->delete();
            DB::table('issue_events')->whereIn('repository_id', $repos)->delete();
            DB::table('issues')->whereIn('repository_id', $repos)->delete();
            $global = DB::table('git_storage_global')->where('id', 1)->lockForUpdate()->sole();
            $accounts = DB::table('git_storage_accounts')->whereIn('repository_id', $repos)->get();
            DB::table('git_storage_global')->where('id', 1)->update(['used_bytes' => $global->used_bytes - $accounts->sum('used_bytes'), 'reserved_bytes' => $global->reserved_bytes - $accounts->sum('reserved_bytes')]);
            $operations = DB::table('git_storage_operations')->whereIn('repository_id', $repos)->pluck('id');
            DB::table('git_native_admissions')->whereIn('operation_id', $operations)->delete();
            DB::table('git_storage_operations')->whereIn('repository_id', $repos)->delete();
            DB::table('git_storage_accounts')->whereIn('repository_id', $repos)->delete();
            DB::table('git_native_stores')->whereIn('repository_id', $repos)->delete();
            must(! DB::table('repository_provision_tickets')->whereIn('repository_id', $repos)->exists(), 'Retain attributed native provisioning tickets for reconciliation');
            DB::table('repository_provision_requests')->whereIn('repository_id', $repos)->delete();
        });
        DB::table('git_credentials')->whereIn('user_id', $ids)->delete();
        DB::table('repository_grants')->whereIn('repository_id', $repos)->delete();
        DB::table('repositories')->whereIn('id', $repos)->delete();
        DB::table('identity_sessions')->whereIn('actor_id', $ids)->delete();
        DB::table('identity_actors')->whereIn('id', $ids)->delete();
        foreach ($context['states'] ?? [] as $hash) {
            DB::table('identity_attempts')->where('state_hash', hex2bin($hash))->delete();
        }
        if (file_exists($file)) {
            unlink($file);
        }
        echo json_encode(['phase' => $phase, 'checks' => $checks]);
        exit;
    } else {
        throw new IdentityFixtureFailure('Unknown fixture phase');
    }
    $context['cookies'] = $jar->toArray();
    file_put_contents($file, Crypt::encryptString(json_encode($context, JSON_THROW_ON_ERROR)));
    chmod($file, 0600);
    echo json_encode(['phase' => $phase, 'checks' => $checks], JSON_THROW_ON_ERROR);
} catch (Throwable $e) {
    $context['cookies'] = $jar->toArray();
    file_put_contents($file, Crypt::encryptString(json_encode($context, JSON_THROW_ON_ERROR)));
    chmod($file, 0600);
    // Fixture diagnostics never echo response bodies, tokens, cookies or credentials.
    fwrite(STDERR, 'Identity journey failed: '.($e instanceof IdentityFixtureFailure ? $e->getMessage() : get_class($e))."\n");
    exit(1);
}
