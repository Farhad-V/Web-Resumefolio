<?php

namespace App\Services;

use App\Identity\CoreIdentity;
use App\Models\IdentityActor;
use Illuminate\Support\Facades\DB;
use Ramsey\Uuid\Uuid;

class GitAuthority
{
    public function issue(IdentityActor $actor, int $generation, string $access): array
    {
        abort_unless(in_array($access, ['read', 'write'], true) && $generation > 0, 422);

        return DB::transaction(function () use ($actor, $generation, $access) {
            $current = IdentityActor::query()->whereKey($actor->id)->lockForUpdate()->first();
            abort_unless($current && $current->active && $current->issuer === config('identity.issuer'), 403);
            $id = Uuid::uuid7();
            $token = bin2hex(random_bytes(32));
            $expiry = now()->addDays(90);
            DB::table('git_credentials')->insert(['id' => $id->getBytes(), 'user_id' => $current->id,
                'token_hash' => hash('sha256', $token, true), 'core_generation' => $generation, 'access' => $access,
                'created_at' => now(), 'expires_at' => $expiry]);

            return ['id' => (string) $id, 'token' => $token, 'expiresAt' => $expiry->toIso8601String()];
        });
    }

    public function authorize(string $token, string $repository, string $operation, CoreIdentity $core): void
    {
        abort_unless(preg_match('/\A[a-f0-9]{64}\z/', $token), 401);
        abort_unless(Uuid::isValid($repository) && (string) Uuid::fromString($repository) === $repository
            && in_array($operation, ['read', 'write'], true), 422);
        DB::transaction(function () use ($token, $repository, $operation, $core) {
            $credential = DB::table('git_credentials')->where('token_hash', hash('sha256', $token, true))->lockForUpdate()->first();
            abort_unless($credential && $credential->revoked_at === null && now()->lt($credential->expires_at), 401);
            $actor = IdentityActor::query()->whereKey($credential->user_id)->lockForUpdate()->first();
            abort_unless($actor && $actor->active && $actor->issuer === config('identity.issuer'), 403);
            $repo = DB::table('repositories')->where('id', Uuid::fromString($repository)->getBytes())->lockForUpdate()->first();
            $grant = DB::table('repository_grants')->where('repository_id', Uuid::fromString($repository)->getBytes())
                ->where('user_id', $actor->id)->lockForUpdate()->first();
            abort_unless($repo && $repo->state === 'active' && $grant && in_array($grant->role, ['reader', 'writer', 'owner'], true), 403);
            abort_unless(in_array($credential->access, ['read', 'write'], true)
                && ($operation === 'read' || ($credential->access === 'write' && in_array($grant->role, ['writer', 'owner'], true))), 403);
            $core->accountStatus($actor->core_subject, (int) $credential->core_generation);
            abort_unless(now()->lt($credential->expires_at), 401);
        });
    }
}
