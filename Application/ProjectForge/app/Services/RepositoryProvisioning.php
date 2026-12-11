<?php

namespace App\Services;

use App\Api\ApiProblem;
use App\Identity\CoreIdentity;
use App\Models\IdentityActor;
use Illuminate\Support\Facades\DB;
use Ramsey\Uuid\Uuid;

class RepositoryProvisioning
{
    // Internal request service only. Native provisioning/activation is a separate step.
    public function request(IdentityActor $actor, int $generation, string $key, string $name, CoreIdentity $core): array
    {
        abort_unless($generation > 0 && preg_match('/\A[A-Za-z0-9._-]{16,128}\z/', $key) === 1, 422);
        $name = trim($name);
        abort_unless(mb_check_encoding($name, 'UTF-8') && mb_strlen($name) >= 1 && mb_strlen($name) <= 120
            && preg_match('/[\x00-\x1f\x7f]/u', $name) === 0, 422);
        $digest = hash('sha256', $key, true);
        $payload = hash('sha256', json_encode(['name' => $name], JSON_THROW_ON_ERROR), true);

        return DB::transaction(function () use ($actor, $generation, $name, $digest, $payload, $core) {
            $current = IdentityActor::query()->whereKey($actor->id)->lockForUpdate()->first();
            abort_unless($current !== null && $current->active && $current->issuer === config('identity.issuer'), 403);
            // Replays must recheck current authority before returning an existing outcome.
            $core->accountStatus($current->core_subject, $generation);
            $existing = DB::table('repository_provision_requests')->where('actor_id', $current->id)
                ->where('request_digest', $digest)->first();
            if ($existing !== null) {
                if (! hash_equals($existing->payload_digest, $payload)) {
                    throw new ApiProblem(409, 'idempotency_conflict');
                }
                $repo = DB::table('repositories')->where('id', $existing->repository_id)->sole();
                abort_unless(hash_equals($repo->owner_id, $current->id), 409);

                return ['id' => (string) Uuid::fromBytes($repo->id), 'state' => $repo->state, 'created' => false];
            }
            $pending = DB::table('repositories')->where('owner_id', $current->id)->where('state', 'provisioning')->count();
            abort_unless($pending < 32, 429);
            $id = Uuid::uuid7();
            DB::table('repositories')->insert(['id' => $id->getBytes(), 'owner_id' => $current->id,
                'display_name' => $name, 'storage_key' => (string) $id, 'state' => 'provisioning',
                'created_at' => now(), 'updated_at' => now()]);
            DB::table('repository_grants')->insert(['repository_id' => $id->getBytes(), 'user_id' => $current->id, 'role' => 'owner']);
            DB::table('repository_provision_requests')->insert(['repository_id' => $id->getBytes(), 'actor_id' => $current->id,
                'request_digest' => $digest, 'payload_digest' => $payload, 'created_at' => now()]);

            return ['id' => (string) $id, 'state' => 'provisioning', 'created' => true];
        });
    }
}
