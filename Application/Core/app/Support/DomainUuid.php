<?php

namespace App\Support;

use Ramsey\Uuid\Uuid;

class DomainUuid
{
    public static function bytes(string $id): string
    {
        abort_unless(Uuid::isValid($id) && (string) Uuid::fromString($id) === $id, 404);

        return Uuid::fromString($id)->getBytes();
    }
}
