<?php

use App\Identity\CoreIdentity;
use GuzzleHttp\Client;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Psr\Http\Message\ResponseInterface;
use Ramsey\Uuid\Uuid;

// Included only by the guarded, run-owned identity fixture.
must(in_array($phase, ['issue_verify', 'issue_denied', 'issue_unavailable'], true), 'Known issue fixture phase');
$apiClient = new Client(['allow_redirects' => false, 'http_errors' => false, 'connect_timeout' => 2, 'timeout' => 5]);
$repositoryId = '11111111-1111-4111-8111-111111111138';
$repositoryBytes = Uuid::fromString($repositoryId)->getBytes();
$base = $forge.'/api/v1/repositories/'.$repositoryId.'/issues';
$send = function (string $method, string $url, string $token, ?array $payload = null, ?string $key = null) use ($apiClient): ResponseInterface {
    $options = ['headers' => ['Accept' => 'application/json', 'Authorization' => 'Bearer '.$token]];
    if ($key !== null) {
        $options['headers']['Idempotency-Key'] = $key;
    }
    if ($payload !== null) {
        $options['json'] = $payload;
    }

    return $apiClient->request($method, $url, $options);
};
$expect = function (ResponseInterface $response, int $status, string $label, ?string $code = null): array {
    must($response->getStatusCode() === $status, $label.' status '.$response->getStatusCode());
    must(str_contains($response->getHeaderLine('Cache-Control'), 'no-store'), $label.' private response');
    $raw = (string) $response->getBody();
    must(strlen($raw) <= 8388608, $label.' serialized budget');
    $value = json_decode($raw, true, flags: JSON_THROW_ON_ERROR);
    must(is_array($value), $label.' JSON object');
    if ($code !== null) {
        must(($value['error']['code'] ?? null) === $code, $label.' safe error code');
        must(is_string($value['correlationId'] ?? null) && Uuid::isValid($value['correlationId']), $label.' diagnostic identity');
    } else {
        must(array_key_exists('data', $value) && ! array_key_exists('error', $value), $label.' success envelope');
    }

    return $value;
};

if ($phase === 'issue_denied' || $phase === 'issue_unavailable') {
    $issue = $context['issues'];
    $status = $phase === 'issue_denied' ? 403 : 503;
    $code = $phase === 'issue_denied' ? 'forbidden' : 'authority_unavailable';
    $expect($send('GET', $base, $issue['read']), $status, 'Current Core blocks issue read', $code);
    $expect($send('POST', $base, $issue['write'], $issue['create'], 'connected-create'), $status, 'Current Core blocks create replay', $code);
    $expect($send('PATCH', $base.'/'.$issue['id'], $issue['write'], $issue['patch'], 'connected-move'), $status, 'Current Core blocks update replay', $code);
    must(DB::table('issues')->where('repository_id', $repositoryBytes)->count() === 2, 'Denied calls create no additional issues');
    must(DB::table('issue_events')->where('repository_id', $repositoryBytes)->count() === 3, 'Denied calls create no additional events');
} else {
    login();
    admitted();
    $actor = DB::table('identity_actors')->where('issuer', $core)->where('core_subject', $context['users'][0]['id'])->sole();
    $session = DB::table('identity_sessions')->where('actor_id', $actor->id)->orderByDesc('expires_at')->first();
    must($session !== null, 'Real admitted OAuth session available');
    $access = Crypt::decryptString($session->access_token);
    $tokens = [];
    foreach (['issue:read' => 'read', 'issue:write' => 'write'] as $scope => $name) {
        $response = call('POST', $core.'/api/identity/actor-token', [
            'headers' => ['Authorization' => 'Bearer '.$access], 'json' => ['scope' => $scope],
        ]);
        must($response->getStatusCode() === 200, 'Real Core mints '.$scope);
        $data = json_decode((string) $response->getBody(), true, flags: JSON_THROW_ON_ERROR);
        must(($data['tokenType'] ?? null) === 'Bearer' && is_string($data['token'] ?? null), 'Narrow token response');
        $claims = app(CoreIdentity::class)->claims($data['token'], $scope);
        must($claims->sub === $context['users'][0]['id'] && $claims->scope === [$scope], 'Actual signed token subject and scope');
        $tokens[$name] = $data['token'];
    }
    $context['issues'] = $tokens;
    $expect($send('GET', $base, $tokens['write']), 403, 'Write token is not issue-read', 'forbidden');
    $expect($send('POST', $base, $tokens['read'], ['title' => 'Denied', 'body' => ''], 'read-only'), 403, 'Read token cannot create', 'forbidden');
    $expect($send('GET', $base, config('identity.status_secret')), 401, 'Status credential cannot read issues', 'invalid_identity');
    $expect($send('GET', $base, $context['read_jwt']), 403, 'Repository scope is not issue scope', 'forbidden');
    $empty = $expect($send('GET', $base, $tokens['read']), 200, 'Initially empty issue list');
    must($empty['data'] === [] && $empty['nextCursor'] === null, 'No invented issue records');

    $create = ['title' => 'Connected synthetic issue', 'body' => 'Plain <b>text</b>',
        'assigneeId' => (string) Uuid::fromBytes($actor->id), 'dueDate' => '2026-12-10', 'dueTimezone' => 'Europe/Berlin'];
    $firstResponse = $send('POST', $base, $tokens['write'], $create, 'connected-create');
    $originalBody = (string) $firstResponse->getBody();
    $first = $expect($firstResponse, 201, 'Real issue creation')['data'];
    must(Uuid::isValid($first['id']) && $first['repositoryId'] === $repositoryId && $first['number'] === 1 && $first['version'] === 1, 'Created identity number and version');
    must($first['body'] === $create['body'] && $first['dueTimezone'] === 'Europe/Berlin', 'Plain text and date semantics retained');
    $fields = array_keys($first);
    sort($fields);
    $expectedFields = ['id', 'repositoryId', 'number', 'title', 'body', 'state', 'priority', 'assigneeId', 'dueDate', 'dueTimezone', 'version'];
    sort($expectedFields);
    must($fields === $expectedFields, 'Only selected Issue fields');
    $retry = $send('POST', $base, $tokens['write'], array_reverse($create, true), 'connected-create');
    $expect($retry, 201, 'Matching reordered create retry');
    must((string) $retry->getBody() === $originalBody, 'Exact create replay');
    $expect($send('POST', $base, $tokens['write'], [...$create, 'title' => 'Different'], 'connected-create'),
        409, 'Changed create key payload', 'idempotency_conflict');
    $second = $expect($send('POST', $base, $tokens['write'], ['title' => 'Second synthetic issue', 'body' => ''], 'connected-second'),
        201, 'Second issue creation')['data'];
    must($second['number'] === 2 && $second['id'] !== $first['id'], 'Repository-local issue allocation');
    $page = $expect($send('GET', $base.'?limit=1', $tokens['read']), 200, 'Issue first page');
    must(count($page['data']) === 1 && $page['data'][0]['id'] === $first['id'] && is_string($page['nextCursor']), 'Real issue ordering and cursor');
    $next = $expect($send('GET', $base.'?'.http_build_query(['limit' => 1, 'cursor' => $page['nextCursor']]), $tokens['read']), 200, 'Issue continuation');
    must(count($next['data']) === 1 && $next['data'][0]['id'] === $second['id'] && $next['nextCursor'] === null, 'No skipped or repeated issue');
    $expect($send('GET', $base.'?'.http_build_query(['limit' => 1, 'state' => 'todo', 'cursor' => $page['nextCursor']]), $tokens['read']),
        422, 'Issue cursor filter mismatch', 'invalid_cursor');

    $patch = ['expectedVersion' => 1, 'state' => 'in_progress', 'body' => '', 'dueDate' => null];
    $moveResponse = $send('PATCH', $base.'/'.$first['id'], $tokens['write'], $patch, 'connected-move');
    $moveBody = (string) $moveResponse->getBody();
    $moved = $expect($moveResponse, 200, 'Real issue move')['data'];
    must($moved['id'] === $first['id'] && $moved['number'] === 1 && $moved['version'] === 2 && $moved['state'] === 'in_progress', 'Move preserves identity and increments version');
    must($moved['dueDate'] === null && $moved['dueTimezone'] === null && $moved['body'] === '', 'Real explicit clearing');
    $moveRetry = $send('PATCH', $base.'/'.$first['id'], $tokens['write'], array_reverse($patch, true), 'connected-move');
    $expect($moveRetry, 200, 'Matching update retry');
    must((string) $moveRetry->getBody() === $moveBody, 'Exact update replay');
    $expect($send('PATCH', $base.'/'.$first['id'], $tokens['write'], [...$patch, 'state' => 'done'], 'connected-move'),
        409, 'Conflicting update payload', 'idempotency_conflict');
    $expect($send('PATCH', $base.'/'.$first['id'], $tokens['write'], ['expectedVersion' => 1, 'state' => 'done'], 'connected-stale'),
        409, 'Real stale version denial', 'version_conflict');
    $laterRetry = $send('POST', $base, $tokens['write'], $create, 'connected-create');
    $expect($laterRetry, 201, 'Create replay after move');
    must((string) $laterRetry->getBody() === $originalBody, 'Create replay does not rewrite saved outcome');
    $filtered = $expect($send('GET', $base.'?state=in_progress', $tokens['read']), 200, 'Real state filter');
    must(count($filtered['data']) === 1 && $filtered['data'][0]['id'] === $first['id'] && $filtered['data'][0]['version'] === 2, 'Replay does not rewind current state');

    $hidden = $forge.'/api/v1/repositories/22222222-2222-4222-8222-222222222238/issues';
    $expect($send('GET', $hidden, $tokens['read']), 404, 'Cross-user issue list hidden', 'resource_not_found');
    $expect($send('POST', $hidden, $tokens['write'], $create, 'cross-user'), 404, 'Cross-user create denied', 'resource_not_found');
    $expect($send('PATCH', $hidden.'/'.$first['id'], $tokens['write'], $patch, 'cross-user'), 404, 'Cross-repository update denied', 'resource_not_found');
    $grant = DB::table('repository_grants')->where('repository_id', $repositoryBytes)->where('user_id', $actor->id)->sole();
    try {
        DB::table('repository_grants')->where('repository_id', $repositoryBytes)->where('user_id', $actor->id)->update(['role' => 'reader']);
        $expect($send('POST', $base, $tokens['write'], $create, 'connected-create'), 403, 'Reader cannot replay writer outcome', 'forbidden');
        $expect($send('PATCH', $base.'/'.$first['id'], $tokens['write'], $patch, 'connected-move'), 403, 'Reader cannot replay move', 'forbidden');
        DB::table('repository_grants')->where('repository_id', $repositoryBytes)->where('user_id', $actor->id)->delete();
        $expect($send('GET', $base.'?'.http_build_query(['limit' => 1, 'cursor' => $page['nextCursor']]), $tokens['read']), 404, 'Revoked issue cursor denied', 'resource_not_found');
        $expect($send('POST', $base, $tokens['write'], $create, 'connected-create'), 404, 'Revoked create replay denied', 'resource_not_found');
        $expect($send('PATCH', $base.'/'.$first['id'], $tokens['write'], $patch, 'connected-move'), 404, 'Revoked update replay denied', 'resource_not_found');
    } finally {
        DB::table('repository_grants')->updateOrInsert(
            ['repository_id' => $repositoryBytes, 'user_id' => $actor->id], ['role' => $grant->role]
        );
    }
    must(DB::table('issues')->where('repository_id', $repositoryBytes)->count() === 2, 'HTTP retries create exactly two intended issues');
    must(DB::table('issue_events')->where('repository_id', $repositoryBytes)->count() === 3, 'Only two creates and one move event');
    must(DB::table('idempotency_records')->where('actor_id', $actor->id)->count() === 3, 'Only three completed write outcomes');
    $context['issues'] = [...$tokens, 'id' => $first['id'], 'create' => $create, 'patch' => $patch];
}
