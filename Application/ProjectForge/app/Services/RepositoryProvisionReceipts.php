<?php

namespace App\Services;

use App\Identity\CoreIdentity;
use App\Models\IdentityActor;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Ramsey\Uuid\Uuid;

/** Trusted executor adapter only. No public endpoint accepts storage identities or receipts. */
class RepositoryProvisionReceipts
{
    private function key(): string
    {
        $key = config('repository_provisioning.signing_key');
        abort_unless(config('repository_provisioning.enabled') === true && is_string($key)
            && preg_match('/\A[a-f0-9]{64}\z/', $key) === 1, 503);

        return $key;
    }

    private function owner(IdentityActor $actor, string $repository, int $generation, CoreIdentity $core): object
    {
        abort_unless($generation > 0 && Uuid::isValid($repository), 422);
        $current = IdentityActor::query()->whereKey($actor->id)->lockForUpdate()->first();
        abort_unless($current !== null && $current->active && $current->issuer === config('identity.issuer'), 403);
        $core->accountStatus($current->core_subject, $generation);
        $repo = DB::table('repositories')->where('id', Uuid::fromString($repository)->getBytes())->lockForUpdate()->sole();
        abort_unless(hash_equals($repo->owner_id, $current->id)
            && DB::table('repository_grants')->where('repository_id', $repo->id)->where('user_id', $current->id)
                ->where('role', 'owner')->lockForUpdate()->first() !== null, 403);

        return $repo;
    }

    public function begin(IdentityActor $actor, int $generation, string $repository, string $filesystem, string $epoch, int $project, CoreIdentity $core): array
    {
        $key = $this->key();
        abort_unless(Uuid::isValid($filesystem) && Uuid::isValid($epoch)
            && (string) Uuid::fromString($filesystem) === $filesystem && (string) Uuid::fromString($epoch) === $epoch
            && $project > 0 && $project < 4294967296, 422);

        return DB::transaction(function () use ($actor, $generation, $repository, $filesystem, $epoch, $project, $core, $key) {
            DB::table('git_storage_global')->where('id', 1)->lockForUpdate()->sole();
            $repo = $this->owner($actor, $repository, $generation, $core);
            $binding = DB::table('repository_provision_tickets')->where('repository_id', $repo->id)->first();
            $store = DB::table('git_native_stores')->where('repository_id', $repo->id)->lockForUpdate()->first();
            if ($binding !== null) {
                abort_unless($store !== null && hash_equals($store->filesystem_uuid, Uuid::fromString($filesystem)->getBytes())
                    && hash_equals($store->epoch, Uuid::fromString($epoch)->getBytes()) && (int) $store->project_id === $project, 409);

                // Return the original ticket, never refresh a consumed/expired native admission.
                return json_decode(Crypt::decryptString($binding->envelope), true, flags: JSON_THROW_ON_ERROR);
            }
            abort_unless($repo->state === 'provisioning' && $store === null, 409);
            $operation = Uuid::uuid7();
            app(GitStorageLedger::class)->reserve((string) $operation, $repository, 0, 1048576, 'allocated', 'provision');
            DB::table('git_native_stores')->insert(['repository_id' => $repo->id,
                'filesystem_uuid' => Uuid::fromString($filesystem)->getBytes(), 'epoch' => Uuid::fromString($epoch)->getBytes(),
                'project_id' => $project, 'enabled' => false]);
            $raw = json_encode(['v' => 1, 'kind' => 'provision', 'operationId' => (string) $operation, 'repositoryId' => $repository,
                'filesystemUuid' => $filesystem, 'epoch' => $epoch, 'projectId' => $project,
                'initialBytes' => 1048576, 'inodeLimit' => 4096, 'expiresAt' => now()->addSeconds(120)->timestamp,
                'nonce' => bin2hex(random_bytes(32))], JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES);
            $envelope = ['payload' => base64_encode($raw), 'signature' => hash_hmac('sha256', $raw, $key)];
            DB::table('repository_provision_tickets')->insert(['repository_id' => $repo->id, 'operation_id' => $operation->getBytes(),
                'ticket_digest' => hash('sha256', $raw, true), 'envelope' => Crypt::encryptString(json_encode($envelope, JSON_THROW_ON_ERROR)),
                'created_at' => now()]);

            return $envelope;
        });
    }

    public function finish(array $envelope): array
    {
        $key = $this->key();
        abort_unless(count($envelope) === 2 && array_diff(array_keys($envelope), ['payload', 'signature']) === []
            && is_string($envelope['payload']) && strlen($envelope['payload']) <= 8192
            && is_string($envelope['signature']) && preg_match('/\A[a-f0-9]{64}\z/', $envelope['signature']) === 1, 422);
        $raw = base64_decode($envelope['payload'], true);
        abort_unless(is_string($raw) && hash_equals(hash_hmac('sha256', $raw, $key), $envelope['signature']), 401);
        $receipt = json_decode($raw, true, flags: JSON_THROW_ON_ERROR);
        $base = ['v', 'kind', 'operationId', 'repositoryId', 'filesystemUuid', 'epoch', 'projectId', 'ticketDigest', 'state', 'fenced'];
        abort_unless(is_array($receipt) && ($receipt['v'] ?? null) === 1 && ($receipt['kind'] ?? null) === 'provision-receipt'
            && in_array($receipt['state'] ?? null, ['initialized', 'uncertain'], true), 422);
        $ready = $receipt['state'] === 'initialized';
        $expected = $ready ? [...$base, 'allocatedBytes', 'inodeLimit'] : $base;
        abort_unless(count($receipt) === count($expected) && array_diff(array_keys($receipt), $expected) === []
            && ($receipt['fenced'] ?? null) === $ready && is_string($receipt['ticketDigest'] ?? null)
            && preg_match('/\A[a-f0-9]{64}\z/', $receipt['ticketDigest']) === 1
            && is_int($receipt['projectId'] ?? null), 422);
        foreach (['operationId', 'repositoryId', 'filesystemUuid', 'epoch'] as $field) {
            abort_unless(is_string($receipt[$field]) && Uuid::isValid($receipt[$field])
                && (string) Uuid::fromString($receipt[$field]) === $receipt[$field], 422);
        }
        if ($ready) {
            abort_unless(is_int($receipt['allocatedBytes'] ?? null) && $receipt['allocatedBytes'] > 0
                && $receipt['allocatedBytes'] <= 1048576 && $receipt['allocatedBytes'] % 1024 === 0
                && ($receipt['inodeLimit'] ?? null) === 4096, 422);
        }

        return DB::transaction(function () use ($receipt, $ready) {
            DB::table('git_storage_global')->where('id', 1)->lockForUpdate()->sole();
            $operation = DB::table('git_storage_operations')->where('id', Uuid::fromString($receipt['operationId'])->getBytes())->lockForUpdate()->sole();
            $binding = DB::table('repository_provision_tickets')->where('operation_id', $operation->id)->lockForUpdate()->sole();
            $store = DB::table('git_native_stores')->where('repository_id', $binding->repository_id)->lockForUpdate()->sole();
            abort_unless($operation->purpose === 'provision' && hash_equals($binding->repository_id, Uuid::fromString($receipt['repositoryId'])->getBytes())
                && hash_equals($operation->repository_id, $binding->repository_id)
                && hash_equals(bin2hex($binding->ticket_digest), $receipt['ticketDigest'])
                && hash_equals($store->filesystem_uuid, Uuid::fromString($receipt['filesystemUuid'])->getBytes())
                && hash_equals($store->epoch, Uuid::fromString($receipt['epoch'])->getBytes()) && (int) $store->project_id === $receipt['projectId'], 403);
            if (! $ready) {
                abort_unless(! $binding->initialized, 409);

                return app(GitStorageLedger::class)->uncertain($receipt['operationId'], (int) $operation->version);
            }
            $result = app(GitStorageLedger::class)->settle($receipt['operationId'], (int) $operation->version, $receipt['allocatedBytes'], true, true);
            DB::table('repository_provision_tickets')->where('repository_id', $binding->repository_id)
                ->update(['initialized' => true, 'allocated_bytes' => $receipt['allocatedBytes']]);

            return $result;
        });
    }

    public function activate(IdentityActor $actor, int $generation, string $repository, CoreIdentity $core): void
    {
        $this->key();
        DB::transaction(function () use ($actor, $generation, $repository, $core) {
            $global = DB::table('git_storage_global')->where('id', 1)->lockForUpdate()->sole();
            abort_unless(! $global->blocked, 503);
            $repo = $this->owner($actor, $repository, $generation, $core);
            $binding = DB::table('repository_provision_tickets')->where('repository_id', $repo->id)->lockForUpdate()->sole();
            $storedEnvelope = json_decode(Crypt::decryptString($binding->envelope), true, flags: JSON_THROW_ON_ERROR);
            $issued = json_decode(base64_decode($storedEnvelope['payload'], true), true, flags: JSON_THROW_ON_ERROR);
            $store = DB::table('git_native_stores')->where('repository_id', $repo->id)->lockForUpdate()->sole();
            abort_unless(hash_equals($store->filesystem_uuid, Uuid::fromString($issued['filesystemUuid'])->getBytes())
                && hash_equals($store->epoch, Uuid::fromString($issued['epoch'])->getBytes())
                && (int) $store->project_id === $issued['projectId'], 409);
            $operation = DB::table('git_storage_operations')->where('id', $binding->operation_id)->lockForUpdate()->sole();
            $account = DB::table('git_storage_accounts')->where('repository_id', $repo->id)->lockForUpdate()->sole();
            abort_unless($binding->initialized && $operation->purpose === 'provision' && $operation->state === 'settled'
                && $account->measurement_kind === 'allocated' && (int) $account->reserved_bytes === 0
                && (int) $account->used_bytes === (int) $binding->allocated_bytes
                && in_array($repo->state, ['provisioning', 'active'], true), 409);
            DB::table('git_native_stores')->where('repository_id', $repo->id)->update(['enabled' => true]);
            DB::table('repositories')->where('id', $repo->id)->update(['state' => 'active', 'updated_at' => now()]);
        });
    }
}
