<?php

namespace App\Api;

use App\Models\IdentityActor;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Ramsey\Uuid\Uuid;
use Throwable;

class ReadCursor
{
    public function context(IdentityActor $actor, string $repository, array $parameters): string
    {
        return hash('sha256', json_encode([(string) Uuid::fromBytes($actor->id), $actor->issuer, $actor->core_subject, $repository, $parameters], JSON_THROW_ON_ERROR));
    }

    public function load(mixed $cursor, IdentityActor $actor, string $context): array
    {
        try {
            if (! is_string($cursor) || ! preg_match('/\A[A-Za-z0-9_-]{1,2048}\z/', $cursor)) {
                throw new \RuntimeException;
            }
            $decodedCursor = base64_decode(strtr($cursor, '-_', '+/'), true);
            if ($decodedCursor === false || rtrim(strtr(base64_encode($decodedCursor), '+/', '-_'), '=') !== $cursor) {
                throw new \RuntimeException;
            }
            json_decode($decodedCursor, true, flags: JSON_THROW_ON_ERROR);
            $data = json_decode(Crypt::decryptString(strtr($cursor, '-_', '+/')), true, flags: JSON_THROW_ON_ERROR);
            if (! is_array($data) || array_keys($data) !== ['version', 'context', 'id'] || $data['version'] !== 1 || $data['context'] !== $context
                || ! is_string($data['id']) || ! Uuid::isValid($data['id']) || (string) Uuid::fromString($data['id']) !== $data['id']) {
                throw new \RuntimeException;
            }
        } catch (Throwable) {
            throw new ApiProblem(422, 'invalid_cursor');
        }
        $row = DB::transaction(function () use ($data, $actor, $context) {
            DB::table('git_read_cursor_mutex')->where('id', 1)->lockForUpdate()->sole();
            DB::table('git_read_cursors')->where('expires_at', '<=', now())->delete();

            return DB::table('git_read_cursors')->where('id', Uuid::fromString($data['id'])->getBytes())->where('actor_id', $actor->id)->where('context_digest', hex2bin($context))->first();
        });
        if (! $row) {
            throw new ApiProblem(409, 'cursor_unavailable');
        }
        try {
            $position = json_decode(Crypt::decryptString($row->payload), true, flags: JSON_THROW_ON_ERROR);
            if (! is_array($position)) {
                throw new \RuntimeException;
            }

            return $position;
        } catch (Throwable) {
            throw new ApiProblem(409, 'cursor_unavailable');
        }
    }

    public function store(IdentityActor $actor, string $context, array $position): string
    {
        $raw = json_encode($position, JSON_THROW_ON_ERROR);
        if (strlen($raw) > 4194304) {
            throw new ApiProblem(409, 'cursor_unavailable');
        }
        $payload = Crypt::encryptString($raw);
        $id = Uuid::uuid7();
        DB::transaction(function () use ($actor, $context, $payload, $id) {
            DB::table('git_read_cursor_mutex')->where('id', 1)->lockForUpdate()->sole();
            DB::table('git_read_cursors')->where('expires_at', '<=', now())->delete();
            $rows = DB::table('git_read_cursors')->orderBy('created_at')->orderBy('id')->get(['id', 'actor_id', 'payload_bytes']);
            while ($rows->count() >= 32 || $rows->sum('payload_bytes') + strlen($payload) > 67108864 || $rows->where('actor_id', $actor->id)->count() >= 8) {
                $oldest = $rows->where('actor_id', $actor->id)->count() >= 8 ? $rows->firstWhere('actor_id', $actor->id) : $rows->first();
                if (! $oldest) {
                    throw new ApiProblem(503, 'dependency_unavailable');
                }
                DB::table('git_read_cursors')->where('id', $oldest->id)->delete();
                $rows = $rows->reject(fn ($row) => $row->id === $oldest->id);
            }
            DB::table('git_read_cursors')->insert(['id' => $id->getBytes(), 'actor_id' => $actor->id, 'context_digest' => hex2bin($context),
                'payload' => $payload, 'payload_bytes' => strlen($payload), 'created_at' => now(), 'expires_at' => now()->addMinutes(10)]);
        });

        return rtrim(strtr(Crypt::encryptString(json_encode(['version' => 1, 'context' => $context, 'id' => (string) $id], JSON_THROW_ON_ERROR)), '+/', '-_'), '=');
    }
}
