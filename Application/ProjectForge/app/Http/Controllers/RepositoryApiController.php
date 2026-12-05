<?php

namespace App\Http\Controllers;

use App\Api\ApiJsonPage;
use App\Api\RepositoryCursor;
use App\Identity\CoreIdentity;
use App\Models\IdentityActor;
use App\Repositories\VisibleRepositories;
use Illuminate\Http\Request;
use Ramsey\Uuid\Uuid;

class RepositoryApiController
{
    public function index(Request $request, CoreIdentity $core, RepositoryCursor $cursors, VisibleRepositories $repositories)
    {
        $claims = $core->claims((string) $request->bearerToken(), 'repository:read');
        $actor = IdentityActor::query()->where('issuer', $claims->iss)->where('core_subject', $claims->sub)->first();
        abort_unless($actor && $actor->active, 404);
        $core->status($claims);
        abort_unless($request->getContent() === '' && array_diff(array_keys($request->query()), ['limit', 'cursor']) === [], 422);
        $value = $request->query('limit', '25');
        abort_unless(is_string($value) && preg_match('/\A[1-9][0-9]{0,2}\z/', $value) && (int) $value <= 100, 422);
        $limit = (int) $value;
        $after = array_key_exists('cursor', $request->query()) ? $cursors->after($request->query('cursor'), $actor, $limit) : null;
        $query = $repositories->query($actor);
        if ($after !== null) {
            $query->where('r.id', '>', Uuid::fromString($after)->getBytes());
        }
        $rows = $query->orderBy('r.id')->limit($limit + 1)->get(['r.id', 'r.display_name']);
        $items = $rows->take($limit)->map(fn ($row) => ['id' => (string) Uuid::fromBytes($row->id), 'displayName' => $row->display_name])->all();

        return ApiJsonPage::response($items, $rows->count() > $limit, fn ($item) => $cursors->issue($actor, $limit, $item['id']));
    }
}
