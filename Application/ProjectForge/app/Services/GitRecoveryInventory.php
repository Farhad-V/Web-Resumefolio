<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;
use Ramsey\Uuid\Uuid;

/** Read-only diagnostic snapshot, never restore, settlement or admission authority. */
class GitRecoveryInventory
{
    public function inspect(string $repository): array
    {
        abort_unless(Uuid::isValid($repository), 422);
        $id = Uuid::fromString($repository)->getBytes();

        return DB::transaction(function () use ($id, $repository) {
            $global = DB::table('git_storage_global')->where('id', 1)->lockForUpdate()->sole();
            $metadata = DB::table('repositories')->where('id', $id)->first();
            abort_unless($metadata !== null, 404);
            $account = DB::table('git_storage_accounts')->where('repository_id', $id)->first();
            $store = DB::table('git_native_stores')->where('repository_id', $id)->first();
            abort_if(DB::table('git_storage_operations')->where('repository_id', $id)->count() > 1000, 413, 'Recovery inventory requires reviewed pagination.');
            $operations = DB::table('git_storage_operations as operation')->leftJoin('git_native_admissions as binding', 'binding.operation_id', '=', 'operation.id')
                ->where('operation.repository_id', $id)->orderBy('operation.id')
                ->get(['operation.*', 'binding.ticket_digest', 'binding.filesystem_uuid', 'binding.epoch', 'binding.project_id']);

            return ['v' => 1, 'kind' => 'forge-recovery-inventory', 'repositoryId' => (string) Uuid::fromString($repository),
                'repositoryState' => $metadata->state, 'accountPresent' => $account !== null,
                'measurementKind' => $account?->measurement_kind, 'usedBytes' => $account ? (int) $account->used_bytes : 0,
                'reservedBytes' => $account ? (int) $account->reserved_bytes : 0, 'admissionBlocked' => (bool) $global->blocked,
                'admissionEnabled' => (bool) (config('identity.enabled') && config('git_authority.enabled') && config('git_broker.enabled')),
                'store' => $store ? ['filesystemUuid' => (string) Uuid::fromBytes($store->filesystem_uuid),
                    'epoch' => (string) Uuid::fromBytes($store->epoch), 'projectId' => (int) $store->project_id, 'enabled' => (bool) $store->enabled] : null,
                'operations' => $operations->map(fn ($row) => [
                    'operationId' => (string) Uuid::fromBytes($row->id), 'state' => $row->state, 'version' => (int) $row->version,
                    'beforeBytes' => (int) $row->before_bytes, 'reservedBytes' => (int) $row->reserved_bytes,
                    'afterBytes' => $row->after_bytes === null ? null : (int) $row->after_bytes,
                    'ticketDigest' => $row->ticket_digest === null ? null : bin2hex($row->ticket_digest),
                    'filesystemUuid' => $row->filesystem_uuid === null ? null : (string) Uuid::fromBytes($row->filesystem_uuid),
                    'epoch' => $row->epoch === null ? null : (string) Uuid::fromBytes($row->epoch),
                    'projectId' => $row->project_id === null ? null : (int) $row->project_id,
                ])->all()];
        });
    }
}
