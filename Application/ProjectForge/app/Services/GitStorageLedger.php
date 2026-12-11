<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;
use Ramsey\Uuid\Uuid;

/** Trusted native-store adapter only. HTTP clients cannot assert stored bytes. */
class GitStorageLedger
{
    /** Read-only recovery inventory; observation never grants cleanup authority. */
    public function inspectRepository(string $repository): array
    {
        abort_unless(Uuid::isValid($repository), 422);
        $id = Uuid::fromString($repository)->getBytes();

        return DB::transaction(function () use ($id, $repository) {
            // Same lock order as mutation, but allow inspection of a tripped
            // ledger and archived repository. Neither condition frees bytes.
            $global = DB::table('git_storage_global')->where('id', 1)->lockForUpdate()->sole();
            abort_unless(DB::table('repositories')->where('id', $id)->exists(), 404);
            $account = DB::table('git_storage_accounts')->where('repository_id', $id)->first();
            $pending = DB::table('git_storage_operations')->where('repository_id', $id)
                ->whereIn('state', ['reserved', 'uncertain'])->orderBy('id')->get();

            return ['repositoryId' => (string) Uuid::fromString($repository), 'admissionBlocked' => (bool) $global->blocked,
                'usedBytes' => $account ? (int) $account->used_bytes : null,
                'reservedBytes' => $account ? (int) $account->reserved_bytes : 0,
                'pendingOperations' => $pending->map(fn ($row) => [
                    'operationId' => (string) Uuid::fromBytes($row->id), 'state' => $row->state,
                    'version' => (int) $row->version, 'beforeBytes' => (int) $row->before_bytes,
                    'reservedBytes' => (int) $row->reserved_bytes,
                    'afterBytes' => $row->after_bytes === null ? null : (int) $row->after_bytes,
                ])->all()];
        });
    }

    private function global(): object
    {
        $global = DB::table('git_storage_global')->where('id', 1)->lockForUpdate()->first();
        abort_unless($global && ! $global->blocked, 503, 'Git storage requires reconciliation.');
        abort_unless(is_int(config('git_storage.global_bytes')) && config('git_storage.global_bytes') > 0
            && config('git_storage.global_bytes') <= 3 * 1024 ** 3
            && is_int(config('git_storage.repository_bytes')) && config('git_storage.repository_bytes') > 0
            && config('git_storage.repository_bytes') <= 512 * 1024 ** 2
            && is_int(config('git_storage.receive_slots')) && config('git_storage.receive_slots') >= 1
            && config('git_storage.receive_slots') <= 2, 503);

        return $global;
    }

    public function reserve(string $operation, string $repository, int $before, int $growth, string $measurement = 'logical', string $purpose = 'receive'): array
    {
        abort_unless(Uuid::isValid($operation) && Uuid::isValid($repository) && $before >= 0
            && $before <= 512 * 1024 ** 2 && $growth > 0 && $growth <= 512 * 1024 ** 2
            && in_array($measurement, ['logical', 'allocated'], true)
            && in_array($purpose, ['receive', 'provision'], true)
            && ($purpose === 'receive' || ($measurement === 'allocated' && $before === 0 && $growth === 1048576)), 422);
        $id = Uuid::fromString($operation)->getBytes();
        $repo = Uuid::fromString($repository)->getBytes();

        return DB::transaction(function () use ($id, $repo, $before, $growth, $measurement, $purpose) {
            $global = $this->global();
            abort_if(DB::table('git_storage_accounts')->where('measurement_kind', '!=', $measurement)->exists(), 409, 'Inventory and reconcile the old measurement basis first.');
            $existing = DB::table('git_storage_operations')->where('id', $id)->lockForUpdate()->first();
            if ($existing) {
                abort_unless(hash_equals($existing->repository_id, $repo) && (int) $existing->before_bytes === $before
                    && (int) $existing->reserved_bytes === $growth && $existing->purpose === $purpose, 409, 'Operation inputs changed.');

                return $this->projection($existing, false);
            }
            $metadata = DB::table('repositories')->where('id', $repo)->lockForUpdate()->first();
            abort_unless($metadata && $metadata->state === ($purpose === 'provision' ? 'provisioning' : 'active'), 403);
            abort_if(DB::table('git_storage_operations')->where('repository_id', $repo)->whereIn('state', ['reserved', 'uncertain'])->exists(), 429, 'Repository receive is already reserved.');
            abort_if(DB::table('git_storage_operations')->whereIn('state', ['reserved', 'uncertain'])->count() >= config('git_storage.receive_slots'), 429, 'Native receive slots are occupied.');
            $account = DB::table('git_storage_accounts')->where('repository_id', $repo)->lockForUpdate()->first();
            $newUsed = $account ? 0 : $before;
            abort_unless(! $account || ((int) $account->used_bytes === $before && (int) $account->reserved_bytes === 0), 409, 'Native store measurement differs from its ledger.');
            abort_if($before + $growth > config('git_storage.repository_bytes')
                || $global->used_bytes + $global->reserved_bytes + $newUsed + $growth > config('git_storage.global_bytes'), 507, 'Git storage allowance is unavailable.');
            if (! $account) {
                DB::table('git_storage_accounts')->insert(['repository_id' => $repo, 'used_bytes' => $before, 'measurement_kind' => $measurement]);
            }
            DB::table('git_storage_accounts')->where('repository_id', $repo)->update(['reserved_bytes' => $growth]);
            DB::table('git_storage_global')->where('id', 1)->update(['used_bytes' => $global->used_bytes + $newUsed, 'reserved_bytes' => $global->reserved_bytes + $growth]);
            DB::table('git_storage_operations')->insert(['id' => $id, 'repository_id' => $repo, 'before_bytes' => $before,
                'reserved_bytes' => $growth, 'purpose' => $purpose, 'state' => 'reserved', 'version' => 1, 'created_at' => now(), 'updated_at' => now()]);

            return $this->projection(DB::table('git_storage_operations')->where('id', $id)->sole(), true);
        });
    }

    public function uncertain(string $operation, int $version): array
    {
        return DB::transaction(function () use ($operation, $version) {
            $this->global();
            $row = $this->operation($operation);
            if ($row->state === 'uncertain') {
                return $this->projection($row, false);
            }
            abort_unless($row->state === 'reserved' && (int) $row->version === $version, 409);
            DB::table('git_storage_operations')->where('id', $row->id)->update(['state' => 'uncertain', 'version' => $row->version + 1, 'updated_at' => now()]);

            return $this->projection($this->operation($operation), false);
        });
    }

    public function settle(string $operation, int $version, int $after, bool $cleanupConfirmed, bool $nativeReceiptVerified = false): array
    {
        abort_unless($after >= 0 && $after <= 3 * 1024 ** 3, 422);

        return DB::transaction(function () use ($operation, $version, $after, $cleanupConfirmed, $nativeReceiptVerified) {
            // Reconciliation may be needed after a capacity trip, so do not
            // discard the retained journal merely because admission is blocked.
            $global = DB::table('git_storage_global')->where('id', 1)->lockForUpdate()->sole();
            $row = $this->operation($operation);
            $account = DB::table('git_storage_accounts')->where('repository_id', $row->repository_id)->lockForUpdate()->sole();
            abort_unless($account->measurement_kind !== 'allocated' || ($nativeReceiptVerified && $after % 1024 === 0), 403, 'A verified fenced native receipt is required.');
            if ($row->state === 'settled') {
                abort_unless((int) $row->after_bytes === $after, 409);

                return $this->projection($row, false);
            }
            abort_unless(in_array($row->state, ['reserved', 'uncertain'], true) && (int) $row->version === $version && $cleanupConfirmed, 409, 'Cleanup is not confirmed or the operation changed.');
            abort_unless((int) $account->used_bytes === (int) $row->before_bytes && (int) $account->reserved_bytes === (int) $row->reserved_bytes, 409);
            if ($after > $row->before_bytes + $row->reserved_bytes) {
                DB::table('git_storage_global')->where('id', 1)->update(['blocked' => true]);
                DB::table('git_storage_operations')->where('id', $row->id)->update(['state' => 'uncertain', 'after_bytes' => $after, 'version' => $row->version + 1, 'updated_at' => now()]);

                return $this->projection($this->operation($operation), false);
            }
            abort_unless($global->reserved_bytes >= $row->reserved_bytes && $global->used_bytes >= $row->before_bytes, 503);
            DB::table('git_storage_global')->where('id', 1)->update(['used_bytes' => $global->used_bytes - $row->before_bytes + $after,
                'reserved_bytes' => $global->reserved_bytes - $row->reserved_bytes]);
            DB::table('git_storage_accounts')->where('repository_id', $row->repository_id)->update(['used_bytes' => $after, 'reserved_bytes' => 0]);
            DB::table('git_storage_operations')->where('id', $row->id)->update(['state' => 'settled', 'after_bytes' => $after, 'version' => $row->version + 1, 'updated_at' => now()]);

            return $this->projection($this->operation($operation), false);
        });
    }

    private function operation(string $operation): object
    {
        abort_unless(Uuid::isValid($operation), 422);

        return DB::table('git_storage_operations')->where('id', Uuid::fromString($operation)->getBytes())->lockForUpdate()->firstOrFail();
    }

    private function projection(object $row, bool $created): array
    {
        return ['operationId' => (string) Uuid::fromBytes($row->id), 'state' => $row->state, 'version' => (int) $row->version, 'created' => $created];
    }
}
