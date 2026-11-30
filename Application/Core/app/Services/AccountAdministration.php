<?php

namespace App\Services;

use App\Auth\SessionContext;
use App\Models\User;
use App\Support\DomainUuid;
use App\Support\IdentityAudit;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

class AccountAdministration
{
    public function change(User $actor, string $targetId, string $operation, string|bool|null $value, int $expectedVersion, SessionContext $context): void
    {
        $targetKey = DomainUuid::bytes($targetId);
        DB::transaction(function () use ($actor, $targetKey, $operation, $value, $expectedVersion, $context) {
            $ids = array_unique([$actor->getKey(), $targetKey]);
            sort($ids, SORT_STRING);
            $locked = [];
            foreach ($ids as $id) {
                $locked[$id] = User::query()->whereKey($id)->lockForUpdate()->firstOrFail();
            }
            $current = $locked[$actor->getKey()];
            $target = $locked[$targetKey];
            Gate::forUser($current)->authorize('manageAccounts', User::class);
            abort_unless($context->administrator($current), 403);
            abort_unless(in_array($operation, ['state', 'administrator', 'revoke_sessions'], true), 422);
            abort_if($actor->getKey() === $targetKey && $operation !== 'revoke_sessions', 403);
            abort_unless((int) $target->version === $expectedVersion, 409, 'The account changed. Reload before trying again.');
            abort_if($target->version >= 9007199254740991 || $target->session_generation >= 9007199254740991, 409);
            $oldState = $target->state;
            $oldAdmin = $target->is_admin;
            if ($operation === 'state') {
                abort_unless(in_array($value, ['active', 'suspended', 'disabled'], true), 422);
                abort_if($target->state === 'invited' && $value !== 'disabled', 422);
                abort_if($value === 'active' && $target->password_hash === null, 422);
                $target->state = $value;
                if ($value !== 'active') {
                    DB::table('password_reset_tokens')->where('email', $target->email_normalized)->delete();
                }
            } elseif ($operation === 'administrator') {
                abort_unless(is_bool($value) && $target->state === 'active', 422);
                $target->is_admin = $value;
            }
            $target->forceFill(['version' => $target->version + 1, 'session_generation' => $target->session_generation + 1])->save();
            DB::table('sessions')->where('user_id', $target->getAuthIdentifier())->delete();
            IdentityAudit::record('account.'.$operation.'_changed', $current, $target, [
                'old_state' => $oldState, 'new_state' => $target->state,
                'old_is_admin' => $oldAdmin, 'new_is_admin' => $target->is_admin,
                'version' => (int) $target->version,
            ]);
        });
    }
}
