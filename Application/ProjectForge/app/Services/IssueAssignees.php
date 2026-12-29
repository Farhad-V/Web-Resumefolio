<?php

namespace App\Services;

use App\Api\ApiJsonPage;
use App\Models\IdentityActor;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Ramsey\Uuid\Uuid;

class IssueAssignees
{
    /** The same local eligibility rule applies to listing and issue mutations. */
    public function eligible(IdentityActor $actor, string $repositoryBytes): Builder
    {
        return DB::table('repository_grants as g')->join('identity_actors as a', 'a.id', '=', 'g.user_id')
            ->where('g.repository_id', $repositoryBytes)
            ->whereIn('g.role', ['reader', 'writer', 'owner'])
            ->where('a.active', true)->where('a.issuer', $actor->issuer);
    }

    public function read(Request $request, IdentityActor $actor, string $repository)
    {
        $bytes = Uuid::fromString($repository)->getBytes();
        // Recheck local write authority in the read query itself, not just in the
        // controller, so a grant revoked between checks cannot expose members.
        $authority = DB::table('repository_grants as caller')
            ->join('repositories as r', 'r.id', '=', 'caller.repository_id')
            ->join('identity_actors as current_actor', 'current_actor.id', '=', 'caller.user_id')
            ->where('caller.repository_id', $bytes)->where('caller.user_id', $actor->id)
            ->whereIn('caller.role', ['writer', 'owner'])->where('r.state', 'active')
            ->where('current_actor.active', true)->where('current_actor.issuer', $actor->issuer)
            ->where('current_actor.core_subject', $actor->core_subject);
        abort_unless($authority->exists(), 403);

        abort_unless($request->getContent() === ''
            && array_diff(array_keys($request->query()), ['limit', 'cursor']) === [], 422);
        $limit = $request->query('limit', '100');
        $cursor = $request->query('cursor');
        abort_unless(is_string($limit) && preg_match('/\A[1-9][0-9]{0,2}\z/', $limit)
            && (int) $limit <= 100, 422);
        abort_unless(! array_key_exists('cursor', $request->query())
            || (is_string($cursor) && Uuid::isValid($cursor)
                && (string) Uuid::fromString($cursor) === $cursor), 422);
        $limit = (int) $limit;

        // A cursor is only a keyset boundary; it never grants access.
        $query = $this->eligible($actor, $bytes)->whereExists($authority);
        if ($cursor !== null) {
            $query->where('g.user_id', '>', Uuid::fromString($cursor)->getBytes());
        }

        $rows = $query->orderBy('g.user_id')->limit($limit + 1)->get(['g.user_id', 'g.role']);
        $items = $rows->take($limit)->map(fn ($row) => [
            'id' => (string) Uuid::fromBytes($row->user_id),
            'role' => $row->role,
            'isSelf' => $row->user_id === $actor->id,
        ])->all();

        return ApiJsonPage::response($items, $rows->count() > $limit, fn ($item) => $item['id']);
    }
}
