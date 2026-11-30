<?php

namespace App\Auth;

use Illuminate\Auth\EloquentUserProvider;
use Illuminate\Contracts\Auth\Authenticatable;
use Ramsey\Uuid\Uuid;

class BinaryUuidUserProvider extends EloquentUserProvider
{
    public function retrieveById($identifier): ?Authenticatable
    {
        if (! is_string($identifier) || ! Uuid::isValid($identifier)) {
            return null;
        }

        return parent::retrieveById(Uuid::fromString($identifier)->getBytes());
    }
}
