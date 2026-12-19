<?php

namespace App\Http\Controllers;

use App\Api\ApiJsonPage;
use App\Api\ReadCursor;
use App\Api\RepositoryCursor;
use App\Identity\CoreIdentity;
use App\Models\IdentityActor;
use App\Repositories\VisibleRepositories;
use App\Services\RepositoryContent;
use App\Services\RepositoryReadClient;
use Illuminate\Http\Request;
use Ramsey\Uuid\Uuid;

class RepositoryApiController
{
    private function actor(Request $request, CoreIdentity $core): IdentityActor
    {
        $claims = $core->claims((string) $request->bearerToken(), 'repository:read');
        $actor = IdentityActor::query()->where('issuer', $claims->iss)->where('core_subject', $claims->sub)->first();
        abort_unless($actor && $actor->active, 404);
        $core->status($claims);

        return $actor;
    }

    public function index(Request $request, CoreIdentity $core, RepositoryCursor $cursors, VisibleRepositories $repositories)
    {
        $actor = $this->actor($request, $core);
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

    public function files(Request $request, CoreIdentity $core, RepositoryReadClient $reader, ReadCursor $cursors, VisibleRepositories $repositories, string $repository)
    {
        return $this->content($request, $core, $reader, $cursors, $repositories, $repository, 'files');
    }

    public function history(Request $request, CoreIdentity $core, RepositoryReadClient $reader, ReadCursor $cursors, VisibleRepositories $repositories, string $repository)
    {
        return $this->content($request, $core, $reader, $cursors, $repositories, $repository, 'history');
    }

    private function content(Request $request, CoreIdentity $core, RepositoryReadClient $reader, ReadCursor $cursors, VisibleRepositories $repositories, string $repository, string $operation)
    {
        $actor = $this->actor($request, $core);
        abort_unless(Uuid::isValid($repository) && (string) Uuid::fromString($repository) === $repository, 404);
        abort_unless($repositories->query($actor)->where('r.id', Uuid::fromString($repository)->getBytes())->exists(), 404);
        $body = app(RepositoryContent::class)->read(
            $request,
            $actor,
            $repository,
            $operation,
            $reader,
            $cursors
        );

        return response($body, 200, ['Content-Type' => 'application/json', 'Cache-Control' => 'no-store', 'Referrer-Policy' => 'no-referrer']);
    }
}
