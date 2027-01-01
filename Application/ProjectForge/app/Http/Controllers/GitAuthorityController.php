<?php

namespace App\Http\Controllers;

use App\Identity\BrowserIdentity;
use App\Identity\CoreIdentity;
use App\Services\GitAuthority;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Ramsey\Uuid\Uuid;

class GitAuthorityController extends Controller
{
    public function index(Request $request, BrowserIdentity $browser, CoreIdentity $core)
    {
        abort_unless($request->getContent() === '', 422);
        $query = $request->query();
        $rawQuery = $request->server('QUERY_STRING', '');
        $cursor = null;
        if ($rawQuery !== '') {
            abort_unless(array_keys($query) === ['cursor'], 422);
            $cursor = $query['cursor'];
            abort_unless(is_string($cursor) && Uuid::isValid($cursor)
                && (string) Uuid::fromString($cursor) === $cursor
                && $rawQuery === 'cursor='.$cursor, 422);
        } else {
            abort_unless($query === [], 422);
        }

        [$actor] = $browser->current($request, $core);
        $credentials = DB::table('git_credentials')->where('user_id', $actor->id);
        if ($cursor !== null) {
            $credentials->where('id', '<', Uuid::fromString($cursor)->getBytes());
        }

        $rows = $credentials->orderByDesc('id')->limit(26)
            ->get(['id', 'access', 'created_at', 'expires_at', 'revoked_at']);
        $page = $rows->take(25);
        $at = now();

        return response()->json([
            'actorId' => (string) Uuid::fromBytes($actor->id),
            'data' => $page->map(function ($row) use ($at) {
                $expiresAt = Carbon::parse($row->expires_at);
                $revokedAt = $row->revoked_at === null ? null : Carbon::parse($row->revoked_at);

                return [
                    'id' => (string) Uuid::fromBytes($row->id),
                    'access' => $row->access,
                    'createdAt' => Carbon::parse($row->created_at)->toIso8601String(),
                    'expiresAt' => $expiresAt->toIso8601String(),
                    'revokedAt' => $revokedAt?->toIso8601String(),
                    // Local metadata only; actual Git admission still requires current authority and repository grants.
                    'status' => $revokedAt !== null ? 'revoked' : ($at->lt($expiresAt) ? 'issued' : 'expired'),
                ];
            })->all(),
            'nextCursor' => $rows->count() > 25 ? (string) Uuid::fromBytes($page->last()->id) : null,
        ])->header('Cache-Control', 'no-store')->header('Referrer-Policy', 'no-referrer');
    }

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
