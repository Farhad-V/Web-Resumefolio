<?php

namespace App\Http\Controllers;

use App\Api\IssueInput;
use App\Identity\CoreIdentity;
use App\Models\IdentityActor;
use App\Repositories\VisibleRepositories;
use App\Services\IssueCreate;
use Illuminate\Http\Request;
use Ramsey\Uuid\Uuid;

class IssueCreateController
{
    public function store(Request $request, CoreIdentity $core, VisibleRepositories $repositories, IssueInput $input, IssueCreate $create, string $repository)
    {
        $claims = $core->claims((string) $request->bearerToken(), 'issue:write');
        $actor = IdentityActor::query()->where('issuer', $claims->iss)->where('core_subject', $claims->sub)->first();
        abort_unless($actor && $actor->active, 404);
        $core->status($claims);
        abort_unless(Uuid::isValid($repository) && (string) Uuid::fromString($repository) === $repository, 404);
        abort_unless($repositories->query($actor)->where('r.id', Uuid::fromString($repository)->getBytes())->exists(), 404);
        $keys = $request->headers->all('idempotency-key');
        abort_unless(count($keys) === 1 && preg_match('/\A[\x21-\x7e]{1,128}\z/', $keys[0]), 422);
        $outcome = $create->create($actor, $repository, $input->create($request), $keys[0]);

        return response($outcome['body'], $outcome['status'], [
            'Content-Type' => 'application/json', 'Cache-Control' => 'no-store', 'Referrer-Policy' => 'no-referrer',
        ]);
    }
}
