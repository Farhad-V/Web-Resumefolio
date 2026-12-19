<?php

namespace App\Http\Controllers;

use App\Identity\CoreIdentity;
use App\Models\IdentityActor;
use App\Repositories\VisibleRepositories;
use App\Services\IssueList;
use Illuminate\Http\Request;
use Ramsey\Uuid\Uuid;

class IssueApiController
{
    public function index(Request $request, CoreIdentity $core, VisibleRepositories $repositories, string $repository)
    {
        $claims = $core->claims((string) $request->bearerToken(), 'issue:read');
        $actor = IdentityActor::query()->where('issuer', $claims->iss)
            ->where('core_subject', $claims->sub)->first();

        abort_unless($actor && $actor->active, 404);

        $core->status($claims);

        abort_unless(Uuid::isValid($repository) && (string) Uuid::fromString($repository) === $repository, 404);

        abort_unless($repositories->query($actor)
            ->where('r.id', Uuid::fromString($repository)->getBytes())
            ->exists(), 404);

        return app(IssueList::class)->read($request, $actor, $repository);
    }
}
