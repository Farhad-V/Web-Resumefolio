<?php

namespace App\Http\Controllers;

use App\Api\ApiProblem;
use App\Identity\BrowserIdentity;
use App\Identity\CoreIdentity;
use App\Services\RepositoryProvisioning;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Ramsey\Uuid\Uuid;
use Throwable;

class RepositoryCreateController
{
    private function enabled(): void
    {
        abort_unless(config('identity.enabled') && config('repository_provisioning.enabled'), 404);
    }

    private function input(Request $request): string
    {
        abort_unless($request->query() === [], 422);
        abort_unless(strtolower(trim(explode(';', $request->header('Content-Type', ''))[0])) === 'application/json', 415);
        $raw = $request->getContent();
        abort_if(strlen($raw) > 4096, 413);
        try {
            $object = json_decode($raw, false, 8, JSON_THROW_ON_ERROR);
        } catch (Throwable) {
            throw new ApiProblem(400, 'invalid_json');
        }
        abort_unless($object instanceof \stdClass && array_keys(get_object_vars($object)) === ['displayName']
            && is_string($object->displayName), 422);
        // The decoded schema is flat and string-only. Count lexical member keys
        // so duplicate/escaped duplicate names cannot be discarded by json_decode.
        $members = 0;
        for ($i = 0,$length = strlen($raw); $i < $length; $i++) {
            if ($raw[$i] !== '"') {
                continue;
            }
            for ($i++; $i < $length; $i++) {
                if ($raw[$i] === '\\') {
                    $i++;
                } elseif ($raw[$i] === '"') {
                    break;
                }
            }
            $next = $i + 1;
            while ($next < $length && str_contains(" \t\r\n", $raw[$next])) {
                $next++;
            }
            if (($raw[$next] ?? '') === ':') {
                $members++;
            }
        }
        abort_unless($members === 1, 422);

        return $object->displayName;
    }

    public function store(Request $request, BrowserIdentity $browser, CoreIdentity $core, RepositoryProvisioning $provisioning)
    {
        $this->enabled();
        [$actor,$access] = $browser->current($request, $core);
        $name = $this->input($request);
        $keys = $request->headers->all('Idempotency-Key');
        abort_unless(count($keys) === 1 && is_string($keys[0]), 422);
        $claims = $core->issuanceContext($access, $actor->core_subject);
        $result = $provisioning->request($actor, $claims->generation, $keys[0], $name, $core);

        return response()->json(['data' => ['id' => $result['id'], 'state' => $result['state']]], 202)
            ->header('Cache-Control', 'no-store')->header('Referrer-Policy', 'no-referrer');
    }

    public function show(Request $request, string $repository, BrowserIdentity $browser, CoreIdentity $core)
    {
        $this->enabled();
        [$actor] = $browser->current($request, $core);
        abort_unless($request->query() === [] && $request->getContent() === '' && Uuid::isValid($repository)
            && (string) Uuid::fromString($repository) === $repository, 422);
        $repo = DB::table('repositories as r')->join('repository_grants as g', 'g.repository_id', '=', 'r.id')
            ->where('r.id', Uuid::fromString($repository)->getBytes())->where('r.owner_id', $actor->id)
            ->where('g.user_id', $actor->id)->where('g.role', 'owner')->whereIn('r.state', ['provisioning', 'active'])
            ->first(['r.id', 'r.display_name', 'r.state']);
        abort_unless($repo !== null, 404);

        return response()->json(['data' => ['id' => (string) Uuid::fromBytes($repo->id), 'displayName' => $repo->display_name, 'state' => $repo->state]])
            ->header('Cache-Control', 'no-store')->header('Referrer-Policy', 'no-referrer');
    }
}
