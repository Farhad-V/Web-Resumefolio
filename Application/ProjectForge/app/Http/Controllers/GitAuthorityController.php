<?php

namespace App\Http\Controllers;

use App\Identity\BrowserIdentity;
use App\Identity\CoreIdentity;
use App\Services\GitAuthority;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Ramsey\Uuid\Uuid;

class GitAuthorityController extends Controller
{
    public function store(Request $request, BrowserIdentity $browser, CoreIdentity $core, GitAuthority $authority)
    {
        abort_unless(array_keys($request->all()) === ['access'], 422);
        $request->validate(['access' => 'required|string|in:read,write']);
        [$actor, $access] = $browser->current($request, $core);
        $claims = $core->issuanceContext($access, $actor->core_subject);
        $core->accountStatus($actor->core_subject, $claims->generation);

        return response()->json(['data' => $authority->issue($actor, $claims->generation, $request->input('access'))], 201)
            ->header('Cache-Control', 'no-store')->header('Referrer-Policy', 'no-referrer');
    }

    public function destroy(Request $request, string $credential, BrowserIdentity $browser, CoreIdentity $core)
    {
        abort_unless($request->all() === [] && Uuid::isValid($credential), 422);
        [$actor] = $browser->current($request, $core);
        $count = DB::table('git_credentials')->where('id', Uuid::fromString($credential)->getBytes())
            ->where('user_id', $actor->id)->update(['revoked_at' => now()]);
        abort_unless($count === 1, 404);

        return response()->noContent()->header('Cache-Control', 'no-store');
    }

    public function authorize(Request $request, GitAuthority $authority, CoreIdentity $core)
    {
        abort_unless(count($request->headers->all('authorization')) === 1 && $request->getUser() === 'git', 401);
        abort_unless(array_diff(array_keys($request->all()), ['repositoryId', 'operation']) === [], 422);
        $request->validate(['repositoryId' => 'required|string|uuid', 'operation' => 'required|string|in:read,write']);
        $authority->authorize((string) $request->getPassword(), $request->input('repositoryId'), $request->input('operation'), $core);

        return response()->noContent()->header('Cache-Control', 'no-store');
    }
}
