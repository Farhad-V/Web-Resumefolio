<?php

namespace App\Policies;

use App\Models\Resume;
use App\Models\User;

class ResumePolicy
{
    public function view(User $actor, Resume $resume): bool
    {
        return $actor->getKey() === $resume->owner_id && $resume->deleted_at === null && $resume->archived_at === null
            && User::query()->whereKey($actor->getKey())->where('state', 'active')->exists();
    }

    public function update(User $actor, Resume $resume): bool
    {
        return $this->view($actor, $resume);
    }
}
