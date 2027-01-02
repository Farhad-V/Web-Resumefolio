<?php

namespace App\Policies;

use App\Models\User;

class UserPolicy
{
    public function invite(User $actor): bool
    {
        return User::query()->whereKey($actor->getKey())
            ->where('state', 'active')->where('is_admin', true)->exists();
    }

    public function manageAccounts(User $actor): bool
    {
        return $this->invite($actor);
    }

    public function viewAccountAudit(User $actor): bool
    {
        return $this->invite($actor);
    }

    public function viewPrivate(User $actor, User $target): bool
    {
        return $actor->getKey() === $target->getKey() && User::query()->whereKey($actor->getKey())->where('state', 'active')->exists();
    }
}
