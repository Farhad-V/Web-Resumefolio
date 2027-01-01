<?php

namespace App\Http\Controllers;

use App\Api\ReadCursor;
use App\Identity\BrowserIdentity;
use App\Identity\CoreIdentity;
use App\Identity\IdentityFailure;
use App\Models\IdentityActor;
use App\Repositories\VisibleRepositories;
use App\Services\RepositoryContent;
use App\Services\RepositoryReadClient;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Ramsey\Uuid\Uuid;
use Throwable;

class IdentityController extends Controller
{
    private function forget(Request $request): void
    {
        DB::table('identity_attempts')->where('binding_hash', hash('sha256', $request->session()->getId(), true))->update(['consumed' => true]);
        DB::table('identity_sessions')->where('session_hash', hash('sha256', $request->session()->getId(), true))->delete();
        $request->session()->invalidate();
        $request->session()->regenerateToken();
    }

    private function safe(callable $action)
    {
        try {
            return $action();
        } catch (Throwable $e) {
            return IdentityFailure::response($e);
        }
    }

    public function start(Request $request, CoreIdentity $core)
    {
        return $this->safe(function () use ($request, $core) {
            abort_unless($request->all() === [], 422);
            $this->forget($request);
            $provider = $core->provider();
            $url = $provider->getAuthorizationUrl(['scope' => ['identity']]);
            DB::table('identity_attempts')->where('expires_at', '<', now()->subDay())->limit(100)->delete();
            DB::table('identity_attempts')->insert(['state_hash' => hash('sha256', $provider->getState(), true),
                'binding_hash' => hash('sha256', $request->session()->getId(), true), 'verifier' => Crypt::encryptString($provider->getPkceCode()),
                'expires_at' => now()->addMinutes(5), 'created_at' => now(), 'consumed' => false]);

            return redirect()->away($url)->withHeaders(['Cache-Control' => 'no-store', 'Referrer-Policy' => 'no-referrer']);
        });
    }

    public function callback(Request $request, CoreIdentity $core)
    {
        return $this->safe(function () use ($request, $core) {
            try {
                abort_unless(array_diff(array_keys($request->all()), ['state', 'code']) === [], 422);
                $state = $request->query('state');
                $code = $request->query('code');
                abort_unless(is_string($state) && preg_match('/\A[A-Za-z0-9_-]{32,128}\z/', $state) && is_string($code) && strlen($code) <= 8192 && $code !== '', 401);
                $verifier = DB::transaction(function () use ($request, $state) {
                    $row = DB::table('identity_attempts')->where('state_hash', hash('sha256', $state, true))->lockForUpdate()->first();
                    abort_unless($row && ! $row->consumed && now()->lt($row->expires_at)
                        && hash_equals($row->binding_hash, hash('sha256', $request->session()->getId(), true)), 401);
                    DB::table('identity_attempts')->where('state_hash', $row->state_hash)->update(['consumed' => true]);

                    return Crypt::decryptString($row->verifier);
                });
                $provider = $core->provider();
                $provider->setPkceCode($verifier);
                $token = $provider->getAccessToken('authorization_code', ['code' => $code]);
                abort_unless($token->getExpires() !== null && $token->getExpires() > time() && $token->getExpires() <= time() + 300 && ! $token->getRefreshToken(), 503);
                $subject = $core->userInfo($token->getToken());
                $this->forget($request);
                DB::transaction(function () use ($request, $token, $subject) {
                    $actor = IdentityActor::query()->where('issuer', config('identity.issuer'))->where('core_subject', $subject)->lockForUpdate()->first();
                    if (! $actor) {
                        $actor = new IdentityActor;
                        $actor->id = Uuid::uuid7()->getBytes();
                        $actor->issuer = config('identity.issuer');
                        $actor->core_subject = $subject;
                        $actor->active = true;
                    }
                    abort_unless($actor->active, 403);
                    $actor->save();
                    DB::table('identity_sessions')->insert(['session_hash' => hash('sha256', $request->session()->getId(), true),
                        'actor_id' => $actor->id, 'expires_at' => Carbon::createFromTimestamp($token->getExpires()), 'access_token' => Crypt::encryptString($token->getToken())]);
                    $request->session()->put('identity.actor', (string) Uuid::fromBytes($actor->id));
                });

                return redirect('/workspace')->withHeaders(['Cache-Control' => 'no-store', 'Referrer-Policy' => 'no-referrer']);
            } catch (Throwable $e) {
                $this->forget($request);
                throw $e;
            }
        });
    }

    public function session(Request $request, CoreIdentity $core)
    {
        return $this->safe(function () use ($request, $core) {
            try {
                [$actor] = app(BrowserIdentity::class)->current($request, $core);
                $id = (string) Uuid::fromBytes($actor->id);

                return response()->json(['data' => ['actorId' => $id, 'userId' => $actor->core_subject]])->header('Cache-Control', 'no-store');
            } catch (Throwable $e) {
                $this->forget($request);
                throw $e;
            }
        });
    }

    public function workspace(Request $request, CoreIdentity $core)
    {
        return $this->safe(function () use ($request, $core) {
            try {
                [$actor] = app(BrowserIdentity::class)->current($request, $core);
            } catch (Throwable $e) {
                $this->forget($request);

                return $this->workspaceFailure($request, $e);
            }
            abort_unless(array_diff(array_keys($request->query()), ['q', 'page']) === [], 422);
            $input = $request->validate(['q' => ['nullable', 'string', 'max:200'], 'page' => ['sometimes', 'integer', 'min:1']]);
            $filter = trim($input['q'] ?? '');
            try {
                $query = app(VisibleRepositories::class)->query($actor);
                if ($filter !== '') {
                    $query->whereRaw("r.display_name LIKE ? ESCAPE '!'", ['%'.str_replace(['!', '%', '_'], ['!!', '!%', '!_'], $filter).'%']);
                }
                $page = $query->orderBy('r.id')->paginate(25, ['r.id', 'r.display_name', 'g.role'])->appends(['q' => $filter]);

                $canCreate = (bool) config('repository_provisioning.enabled');
                $pending = $canCreate ? DB::table('repositories as r')->join('repository_grants as g', 'g.repository_id', '=', 'r.id')
                    ->where('r.owner_id', $actor->id)->where('g.user_id', $actor->id)->where('g.role', 'owner')
                    ->where('r.state', 'provisioning')->orderByDesc('r.created_at')->orderByDesc('r.id')->limit(32)
                    ->get(['r.id', 'r.display_name', 'r.state'])->map(fn ($row) => ['id' => (string) Uuid::fromBytes($row->id),
                        'displayName' => $row->display_name, 'state' => $row->state])->all() : [];

                return $this->workspacePage($request, 'Workspace', ['coreUrl' => config('identity.issuer'),
                    'actorId' => (string) Uuid::fromBytes($actor->id),
                    'canCreateRepository' => $canCreate, 'gitCredentialsEnabled' => (bool) config('git_authority.enabled'), 'pendingRepositories' => $pending, 'filters' => ['q' => $filter],
                    'repositories' => ['data' => $page->getCollection()->map(fn ($row) => ['id' => (string) Uuid::fromBytes($row->id), 'displayName' => $row->display_name, 'role' => $row->role])->all(),
                        'total' => $page->total(), 'currentPage' => $page->currentPage(), 'lastPage' => $page->lastPage(),
                        'previousUrl' => $page->previousPageUrl(), 'nextUrl' => $page->nextPageUrl()]]);
            } catch (Throwable $e) {
                return $this->workspaceFailure($request, $e);
            }
        });
    }

    public function repositoryDetail(Request $request, CoreIdentity $core, string $repository)
    {
        return $this->safe(function () use ($request, $core, $repository) {
            try {
                [$actor] = app(BrowserIdentity::class)->current($request, $core);
            } catch (Throwable $e) {
                $this->forget($request);

                return $this->workspaceFailure($request, $e);
            }

            try {
                abort_unless($request->query() === [] && $request->getContent() === '', 422);

                abort_unless(
                    Uuid::isValid($repository)
                    && (string) Uuid::fromString($repository) === $repository,
                    404
                );

                $row = app(VisibleRepositories::class)->query($actor)
                    ->where('r.id', Uuid::fromString($repository)->getBytes())
                    ->first(['r.id', 'r.display_name', 'g.role']);

                abort_unless($row !== null, 404);

                return $this->workspacePage($request, 'RepositoryDetail', [
                    'coreUrl' => config('identity.issuer'),
                    'repository' => [
                        'id' => (string) Uuid::fromBytes($row->id),
                        'displayName' => $row->display_name,
                        'role' => $row->role,
                    ],
                    'repositoryReadEnabled' => (bool) config('repository_read.enabled'),
                    'gitCredentialsEnabled' => (bool) config('git_authority.enabled'),
                ]);
            } catch (Throwable $e) {
                return $this->workspaceFailure($request, $e);
            }
        });
    }

    public function repositoryContent(
        Request $request,
        CoreIdentity $core,
        string $repository,
        string $operation
    ) {
        return $this->safe(function () use ($request, $core, $repository, $operation) {
            try {
                [$actor] = app(BrowserIdentity::class)->current($request, $core);
            } catch (Throwable $e) {
                $this->forget($request);

                return $this->workspaceFailure($request, $e);
            }

            try {
                abort_unless(
                    Uuid::isValid($repository)
                    && (string) Uuid::fromString($repository) === $repository,
                    404
                );

                abort_unless(
                    app(VisibleRepositories::class)->query($actor)
                        ->where('r.id', Uuid::fromString($repository)->getBytes())
                        ->exists(),
                    404
                );

                abort_unless(config('repository_read.enabled'), 503);

                $body = app(RepositoryContent::class)->read(
                    $request,
                    $actor,
                    $repository,
                    $operation,
                    app(RepositoryReadClient::class),
                    app(ReadCursor::class)
                );

                return response($body, 200, [
                    'Content-Type' => 'application/json',
                    'Cache-Control' => 'no-store',
                    'Referrer-Policy' => 'no-referrer',
                    'X-Content-Type-Options' => 'nosniff',
                ]);
            } catch (Throwable $e) {
                return $this->workspaceFailure($request, $e);
            }
        });
    }

    private function workspacePage(Request $request, string $component, array $props, int $status = 200)
    {
        $response = Inertia::render($component, ['appName' => config('app.name'), ...$props])->toResponse($request);
        $response->setStatusCode($status);
        $response->headers->add(['Cache-Control' => 'no-store', 'Referrer-Policy' => 'no-referrer']);

        return $response;
    }

    private function workspaceFailure(Request $request, Throwable $e)
    {
        $failure = IdentityFailure::response($e);
        if ($request->expectsJson()) {
            return $failure;
        }

        return $this->workspacePage($request, 'WorkspaceAccess', ['status' => $failure->getStatusCode(),
            'correlationId' => $failure->getData(true)['correlationId']], $failure->getStatusCode());
    }

    public function api(Request $request, CoreIdentity $core)
    {
        return $this->safe(function () use ($request, $core) {
            abort_unless($request->all() === [], 422);
            $claims = $core->claims((string) $request->bearerToken());
            $actor = IdentityActor::query()->where('issuer', $claims->iss)->where('core_subject', $claims->sub)->first();
            abort_unless($actor && $actor->active, 404);
            $core->status($claims);

            return response()->json(['data' => ['userId' => $claims->sub]])->header('Cache-Control', 'no-store');
        });
    }

    public function logout(Request $request)
    {
        $this->forget($request);

        return response()->noContent()->header('Cache-Control', 'no-store');
    }
}
