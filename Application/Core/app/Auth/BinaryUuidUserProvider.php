<?php

namespace App\Auth;

use Illuminate\Auth\EloquentUserProvider;
use Illuminate\Contracts\Auth\Authenticatable;
use Ramsey\Uuid\Uuid;

class BinaryUuidUserProvider extends EloquentUserProvider
{
    public function retrieveByCredentials(array $credentials): ?Authenticatable
    {
        if (! is_string($credentials['email'] ?? null)) {
            return null;
        }

        return $this->createModel()->newQuery()
            ->where('email_normalized', mb_strtolower(trim($credentials['email'])))
            ->where('state', 'active')->first();
    }

    // Remember-me cookies are deliberately unsupported: every session has a
    // bounded lifetime and requires a fresh selected login flow.
    public function retrieveByToken($identifier, $token): ?Authenticatable
    {
        return null;
    }

    public function retrieveById($identifier): ?Authenticatable
    {
        if (! is_string($identifier) || ! Uuid::isValid($identifier)) {
            return null;
        }

        return parent::retrieveById(Uuid::fromString($identifier)->getBytes());
    }
}
