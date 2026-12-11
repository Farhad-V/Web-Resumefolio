<?php

use App\Models\IdentityActor;
use Illuminate\Support\Facades\DB;
use Ramsey\Uuid\Uuid;

// Included only by the testing/database-guarded identity journey.
$url = $forge.'/workspace/repositories';
$headers = ['Accept' => 'application/json', 'Idempotency-Key' => 'connected-create-'.$run];
$withoutCsrf = $http->post($url, ['headers' => $headers, 'json' => ['displayName' => 'Connected pending repository']]);
must($withoutCsrf->getStatusCode() === 419, 'Repository creation requires real HTTP CSRF');
$first = call('POST', $url, ['headers' => $headers, 'json' => ['displayName' => 'Connected pending repository']]);
must($first->getStatusCode() === 202, 'Authenticated browser creates pending repository');
$data = json_decode((string) $first->getBody(), true, flags: JSON_THROW_ON_ERROR);
must(array_keys($data) === ['data'] && array_keys($data['data']) === ['id', 'state'] && $data['data']['state'] === 'provisioning',
    'Creation reveals only pending ID/state');
$id = $data['data']['id'];
must(Uuid::isValid($id), 'Server-generated repository ID');
$replay = call('POST', $url, ['headers' => $headers, 'json' => ['displayName' => 'Connected pending repository']]);
must($replay->getStatusCode() === 202 && json_decode((string) $replay->getBody(), true)['data']['id'] === $id, 'Real browser replay returns same repository');
must(call('POST', $url, ['headers' => $headers, 'json' => ['displayName' => 'Changed']])->getStatusCode() === 409, 'Changed request conflicts');
must(call('POST', $url, ['headers' => $headers, 'json' => ['displayName' => 'Demo', 'ownerId' => $context['users'][1]['id']]])->getStatusCode() === 422,
    'Caller-selected owner denied');
must(call('GET', $url.'/'.$id.'/provisioning', ['headers' => ['Accept' => 'application/json']])->getStatusCode() === 200, 'Owner sees pending status');
$repo = DB::table('repositories')->where('id', Uuid::fromString($id)->getBytes())->sole();
$owner = IdentityActor::query()->whereKey($repo->owner_id)->sole();
must($owner->core_subject === $context['users'][0]['id'] && $repo->state === 'provisioning', 'Owner derives from actual admitted Core identity');
must(! DB::table('git_native_stores')->where('repository_id', $repo->id)->exists(), 'Request does not create native storage');
must(call('POST', $forge.'/identity/logout')->getStatusCode() === 204, 'Receiving session revoked');
must(call('POST', $url, ['headers' => $headers, 'json' => ['displayName' => 'Connected pending repository']])->getStatusCode() === 401, 'Revoked receiving session cannot replay creation');
admitted();
