<?php

use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Ramsey\Uuid\Uuid;

// Loaded only through the testing/database-guarded identity journey.
if ($phase === 'jwks_before') {
    $context['rotation_old'] = $context['jwt'];
    $row = DB::table('identity_sessions')
        ->where('actor_id', Uuid::fromString($context['actor_id'] ?? json_decode((string) call('GET', $forge.'/identity/session')->getBody(), true)['data']['actorId'])->getBytes())
        ->orderByDesc('expires_at')->first();
    must($row !== null, 'Existing OAuth session retained for rotation');
    $context['rotation_access'] = Crypt::decryptString($row->access_token);
}
$discovery = call('GET', $core.'/.well-known/jwks.json');
must($discovery->getStatusCode() === 200, 'Real Core JWKS discovery');
$keys = json_decode((string) $discovery->getBody(), true, flags: JSON_THROW_ON_ERROR)['keys'];
$kids = array_column($keys, 'kid');
$mint = function () use ($core, &$context): string {
    $response = call('POST', $core.'/api/identity/actor-token', [
        'headers' => ['Authorization' => 'Bearer '.$context['rotation_access']],
        'json' => ['scope' => 'identity:inspect'],
    ]);
    must($response->getStatusCode() === 200, 'Original OAuth credential survives actor-key rotation');

    return json_decode((string) $response->getBody(), true, flags: JSON_THROW_ON_ERROR)['token'];
};
$check = function (string $token, int $status) use ($forge): void {
    must(call('GET', $forge.'/api/identity', ['headers' => ['Authorization' => 'Bearer '.$token]])->getStatusCode() === $status, 'Real Forge rotation authorization '.$status);
};
if ($phase === 'jwks_before') {
    must($kids === ['fixture-actor-a'], 'Initial public key A');
    $check($context['rotation_old'], 200);
} elseif ($phase === 'jwks_overlap') {
    must(in_array('fixture-actor-a', $kids, true) && in_array('fixture-actor-b', $kids, true), 'Both overlap public keys published');
    $context['rotation_new'] = $mint();
    $header = json_decode(base64_decode(strtr(explode('.', $context['rotation_new'])[0], '-_', '+/')), true, flags: JSON_THROW_ON_ERROR);
    must($header['kid'] === 'fixture-actor-b', 'Core signs using new key B');
    $check($context['rotation_old'], 200);
    $check($context['rotation_new'], 200);
} else {
    must($kids === ['fixture-actor-b'], 'A omitted beyond overlap');
    $check($context['rotation_old'], 401);
    $check($context['rotation_new'], 200);
    $check($mint(), 200);
    unset($context['rotation_old'], $context['rotation_new'], $context['rotation_access']);
}
