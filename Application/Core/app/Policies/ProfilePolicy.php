<?php

namespace App\Policies;

use App\Models\Profile;
use App\Models\User;

class ProfilePolicy
{
    public function view(User $actor, Profile $profile): bool
    {
        return $actor->getKey() === $profile->owner_id && User::query()->whereKey($actor->getKey())->where('state', 'active')->exists();
    }

    public function update(User $actor, Profile $profile): bool
    {
        return $this->view($actor, $profile);
    }
}
