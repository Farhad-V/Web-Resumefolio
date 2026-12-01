<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;
use Ramsey\Uuid\Uuid;

/** Purpose-authenticated adapter only; public callers cannot obtain native tickets. */
class GitNativeAdmission
{
    private function key(): string
    {
        $key = config('git_broker.signing_key');
        abort_unless(config('git_broker.enabled') && is_string($key) && preg_match('/\A[a-f0-9]{64}\z/', $key), 503);

        return $key;
    }

    public function issue(string $operation, string $repository, int $before, int $growth): array
    {
        $key = $this->key();
        abort_unless($before % 1024 === 0 && $growth >= 1024 && $growth % 1024 === 0, 422);

        return DB::transaction(function () use ($operation, $repository, $before, $growth, $key) {
            $reserved = app(GitStorageLedger::class)->reserve($operation, $repository, $before, $growth, 'allocated');
            abort_unless($reserved['created'], 409, 'An operation ticket is never reissued.');
            $store = DB::table('git_native_stores')->where('repository_id', Uuid::fromString($repository)->getBytes())->lockForUpdate()->first();
            abort_unless($store && $store->enabled && $store->project_id > 0, 403);
            abort_if(DB::table('git_native_admissions as admission')->join('git_storage_operations as operation', 'operation.id', '=', 'admission.operation_id')
                ->where('operation.repository_id', Uuid::fromString($repository)->getBytes())
                ->where(fn ($query) => $query->where('admission.filesystem_uuid', '!=', $store->filesystem_uuid)
                    ->orWhere('admission.epoch', '!=', $store->epoch)->orWhere('admission.project_id', '!=', $store->project_id))->exists(), 409, 'Native store identity requires reviewed migration.');
            $payload = json_encode(['v' => 1, 'kind' => 'receive', 'operationId' => $operation, 'repositoryId' => $repository,
                'filesystemUuid' => (string) Uuid::fromBytes($store->filesystem_uuid), 'epoch' => (string) Uuid::fromBytes($store->epoch),
                'projectId' => (int) $store->project_id, 'beforeBytes' => $before, 'growthBytes' => $growth,
                'expiresAt' => now()->addSeconds(120)->timestamp, 'nonce' => bin2hex(random_bytes(32))], JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES);
            DB::table('git_native_admissions')->insert(['operation_id' => Uuid::fromString($operation)->getBytes(),
                'ticket_digest' => hash('sha256', $payload, true), 'filesystem_uuid' => $store->filesystem_uuid,
                'epoch' => $store->epoch, 'project_id' => $store->project_id, 'created_at' => now()]);

            return ['payload' => base64_encode($payload), 'signature' => hash_hmac('sha256', $payload, $key)];
        });
    }

    public function finish(array $envelope): array
    {
        $key = $this->key();
        abort_unless(count($envelope) === 2 && array_diff(array_keys($envelope), ['payload', 'signature']) === [] && is_string($envelope['payload'])
            && is_string($envelope['signature']) && strlen($envelope['payload']) <= 8192, 422);
        $raw = base64_decode($envelope['payload'], true);
        abort_unless(is_string($raw) && hash_equals(hash_hmac('sha256', $raw, $key), $envelope['signature']), 401);
        $receipt = json_decode($raw, true, flags: JSON_THROW_ON_ERROR);
        abort_unless(is_array($receipt) && ($receipt['v'] ?? null) === 1 && ($receipt['kind'] ?? null) === 'receipt'
            && in_array($receipt['state'] ?? null, ['closed', 'uncertain'], true)
            && is_string($receipt['operationId'] ?? null) && Uuid::isValid($receipt['operationId'])
            && is_string($receipt['ticketDigest'] ?? null) && preg_match('/\A[a-f0-9]{64}\z/', $receipt['ticketDigest']), 422);

        return DB::transaction(function () use ($receipt) {
            DB::table('git_storage_global')->where('id', 1)->lockForUpdate()->sole();
            $id = Uuid::fromString($receipt['operationId'])->getBytes();
            $binding = DB::table('git_native_admissions')->where('operation_id', $id)->lockForUpdate()->sole();
            abort_unless(hash_equals(bin2hex($binding->ticket_digest), $receipt['ticketDigest']), 403);
            $operation = DB::table('git_storage_operations')->where('id', $id)->lockForUpdate()->sole();
            if ($receipt['state'] === 'uncertain') {
                return app(GitStorageLedger::class)->uncertain($receipt['operationId'], (int) $operation->version);
            }
            abort_unless(($receipt['fenced'] ?? null) === true && is_int($receipt['afterBytes'] ?? null), 422);

            return app(GitStorageLedger::class)->settle($receipt['operationId'], (int) $operation->version, $receipt['afterBytes'], true, true);
        });
    }
}
