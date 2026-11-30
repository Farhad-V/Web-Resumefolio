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
}
