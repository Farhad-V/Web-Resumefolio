<?php

namespace App\Api;

use App\Models\IdentityActor;
use Illuminate\Support\Facades\Crypt;
use Ramsey\Uuid\Uuid;
use Throwable;

class RepositoryCursor
{
    private function context(IdentityActor $actor, int $limit): array
    {
        return ['version' => 1, 'actor' => (string) Uuid::fromBytes($actor->id), 'issuer' => hash('sha256', $actor->issuer),
            'subject' => $actor->core_subject, 'operation' => 'repository-list', 'order' => 'public-uuid-ascending', 'limit' => $limit];
    }

    public function after(mixed $cursor, IdentityActor $actor, int $limit): string
    {
        try {
            if (! is_string($cursor) || ! preg_match('/\A[\x21-\x7e]{1,2048}\z/', $cursor)) {
                throw new \RuntimeException;
            }
            $data = json_decode(Crypt::decryptString($cursor), true, flags: JSON_THROW_ON_ERROR);
            if (! is_array($data) || array_diff_key($data, ['after' => true]) !== $this->context($actor, $limit)
                || ! is_string($data['after'] ?? null) || ! Uuid::isValid($data['after']) || (string) Uuid::fromString($data['after']) !== $data['after']) {
                throw new \RuntimeException;
            }

            return $data['after'];
        } catch (Throwable) {
            throw new ApiProblem(422, 'invalid_cursor');
        }
    }

    public function issue(IdentityActor $actor, int $limit, string $after): string
    {
        $cursor = Crypt::encryptString(json_encode([...$this->context($actor, $limit), 'after' => $after], JSON_THROW_ON_ERROR));
        if (strlen($cursor) > 2048) {
            throw new \RuntimeException('Cursor representation exceeds the selected bound.');
        }

        return $cursor;
    }
}
