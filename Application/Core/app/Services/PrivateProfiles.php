<?php

namespace App\Services;

use App\Auth\SessionContext;
use App\Models\Profile;
use App\Models\User;
use App\Support\DomainUuid;
use App\Support\IdentityAudit;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

class PrivateProfiles
{
    public function update(User $actor, string $profileId, int $version, array $entries, SessionContext $context): void
    {
        DB::transaction(function () use ($actor, $profileId, $version, $entries, $context) {
            $user = User::query()->whereKey($actor->getKey())->lockForUpdate()->firstOrFail();
            abort_unless($context->admitted($user), 403);
            $profile = Profile::query()->whereKey(DomainUuid::bytes($profileId))->where('owner_id', $user->getKey())->lockForUpdate()->firstOrFail();
            Gate::forUser($user)->authorize('update', $profile);
            abort_unless((int) $profile->version === $version, 409, 'This profile changed. Reload before saving again.');
            abort_if($profile->version >= 9007199254740991, 409);
            $profile->forceFill(['version' => $profile->version + 1, 'content_json' => ['entries' => $entries]])->save();
            IdentityAudit::record('profile.updated', $user, $profile, ['version' => (int) $profile->version]);
        });
    }
}
