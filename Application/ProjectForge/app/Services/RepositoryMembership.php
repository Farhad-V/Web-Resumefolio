<?php

namespace App\Services;

use App\Api\ApiProblem;
use App\Api\StrictJsonObject;
use App\Models\IdentityActor;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Ramsey\Uuid\Uuid;

class RepositoryMembership
{
    private const MAX_VERSION = 9007199254740991;

    private function uuid(mixed $value): bool
    {
        return is_string($value) && Uuid::isValid($value) && (string) Uuid::fromString($value) === $value;
    }

    // Same lock order as issue mutations: current actor, repository, grant.
    // The repository lock serializes membership transitions with native and issue admission.
    private function owner(IdentityActor $actor, string $repository): object
    {
        $current = IdentityActor::query()->whereKey($actor->id)->lockForUpdate()->first();
        abort_unless($current && $current->active && $current->issuer === $actor->issuer
            && $current->core_subject === $actor->core_subject, 404);
        $repo = DB::table('repositories')->where('id', $repository)->lockForUpdate()->first();
        $grant = DB::table('repository_grants')->where('repository_id', $repository)
            ->where('user_id', $actor->id)->lockForUpdate()->first();
        abort_unless($repo && $repo->state === 'active' && $grant
            && in_array($grant->role, ['reader', 'writer', 'owner'], true), 404);
        abort_unless($grant->role === 'owner' && $repo->owner_id === $actor->id, 403);

        return $repo;
    }

    public function read(Request $request, IdentityActor $actor, string $id)
    {
        abort_unless($this->uuid($id), 404);
        $repository = Uuid::fromString($id)->getBytes();

        $result = DB::transaction(function () use ($request, $actor, $repository, $id) {
            $repo = $this->owner($actor, $repository);
            abort_unless($request->getContent() === ''
                && array_diff(array_keys($request->query()), ['cursor', 'version']) === [], 422);
            $cursor = $request->query('cursor');
            $version = $request->query('version');
            abort_unless($request->query() === [] || ($this->uuid($cursor) && is_string($version)
                && preg_match('/\A[1-9][0-9]{0,15}\z/', $version) && (int) $version <= self::MAX_VERSION), 422);
            if ($cursor !== null && (int) $repo->version !== (int) $version) {
                throw new ApiProblem(409, 'version_conflict');
            }
            $query = DB::table('repository_grants as g')->join('identity_actors as a', 'a.id', '=', 'g.user_id')
                ->where('g.repository_id', $repository)->where('a.issuer', $actor->issuer)
                ->whereIn('g.role', ['reader', 'writer', 'owner']);
            if ($cursor !== null) {
                $query->where('g.user_id', '>', Uuid::fromString($cursor)->getBytes());
            }
            $rows = $query->orderBy('g.user_id')->limit(101)->get(['g.user_id', 'g.role', 'a.active']);
            $members = $rows->take(100)->map(fn ($row) => [
                'id' => (string) Uuid::fromBytes($row->user_id),
                'role' => $row->role,
                'active' => (bool) $row->active,
                'isSelf' => $row->user_id === $actor->id,
            ])->all();

            return ['repositoryId' => $id, 'version' => (int) $repo->version, 'data' => $members,
                'nextCursor' => $rows->count() > 100 ? $members[count($members) - 1]['id'] : null];
        }, 3);

        return response()->json($result)->header('Cache-Control', 'no-store')->header('Referrer-Policy', 'no-referrer');
    }

    public function update(Request $request, IdentityActor $actor, string $id, string $memberId)
    {
        abort_unless($this->uuid($id) && $this->uuid($memberId), 404);
        $repository = Uuid::fromString($id)->getBytes();
        $member = Uuid::fromString($memberId)->getBytes();

        $result = DB::transaction(function () use ($request, $actor, $repository, $member, $id, $memberId) {
            $repo = $this->owner($actor, $repository);
            $input = StrictJsonObject::read($request, 1024);
            abort_unless(count($input) === 2 && array_key_exists('role', $input)
                && isset($input['expectedVersion']) && is_int($input['expectedVersion'])
                && $input['expectedVersion'] >= 1 && $input['expectedVersion'] <= self::MAX_VERSION
                && in_array($input['role'], [null, 'reader', 'writer'], true), 422);
            abort_unless($member !== $repo->owner_id, 403);
            if ((int) $repo->version !== $input['expectedVersion']) {
                throw new ApiProblem(409, 'version_conflict');
            }
            $target = IdentityActor::query()->whereKey($member)->lockForUpdate()->first();
            abort_unless($target && $target->issuer === $actor->issuer, 422);
            $grant = DB::table('repository_grants')->where('repository_id', $repository)
                ->where('user_id', $member)->lockForUpdate()->first();
            $role = $input['role'];
            $previous = $grant?->role;
            abort_unless($previous === null || in_array($previous, ['reader', 'writer'], true), 403);
            abort_unless($role === null || $target->active, 422);

            if ($role === $previous) {
                return ['repositoryId' => $id, 'memberId' => $memberId, 'role' => $role, 'version' => (int) $repo->version];
            }
            abort_unless($repo->version < self::MAX_VERSION, 409);
            $version = (int) $repo->version + 1;
            if ($role === null) {
                DB::table('repository_grants')->where('repository_id', $repository)->where('user_id', $member)->delete();
            } else {
                DB::table('repository_grants')->updateOrInsert(['repository_id' => $repository, 'user_id' => $member], ['role' => $role]);
            }
            DB::table('repositories')->where('id', $repository)->update(['version' => $version, 'updated_at' => now()]);
            DB::table('repository_grant_events')->insert([
                'id' => Uuid::uuid7()->getBytes(), 'repository_id' => $repository,
                'actor_id' => $actor->id, 'member_id' => $member,
                'from_role' => $previous, 'to_role' => $role, 'version' => $version, 'created_at' => now(),
            ]);

            return ['repositoryId' => $id, 'memberId' => $memberId, 'role' => $role, 'version' => $version];
        }, 3);

        return response()->json(['data' => $result])->header('Cache-Control', 'no-store')->header('Referrer-Policy', 'no-referrer');
    }
}
