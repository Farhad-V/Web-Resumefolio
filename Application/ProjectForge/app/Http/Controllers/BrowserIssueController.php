<?php

namespace App\Http\Controllers;

use App\Api\IssueInput;
use App\Identity\BrowserIdentity;
use App\Identity\CoreIdentity;
use App\Models\IdentityActor;
use App\Repositories\VisibleRepositories;
use App\Services\IssueAssignees;
use App\Services\IssueCreate;
use App\Services\IssueList;
use App\Services\IssueUpdate;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Ramsey\Uuid\Uuid;
use Throwable;

class BrowserIssueController
{
    private function actor(Request $request, CoreIdentity $core, string $repository): IdentityActor
    {
        try {
            [$actor] = app(BrowserIdentity::class)->current($request, $core);
        } catch (Throwable $e) {
            DB::table('identity_sessions')
                ->where('session_hash', hash('sha256', $request->session()->getId(), true))
                ->delete();

            $request->session()->invalidate();
            $request->session()->regenerateToken();

            throw $e;
        }

        abort_unless(Uuid::isValid($repository) && (string) Uuid::fromString($repository) === $repository, 404);

        abort_unless(app(VisibleRepositories::class)->query($actor)
            ->where('r.id', Uuid::fromString($repository)->getBytes())
            ->exists(), 404);

        return $actor;
    }

    private function key(Request $request): string
    {
        $keys = $request->headers->all('idempotency-key');

        abort_unless(count($keys) === 1 && preg_match('/\A[\x21-\x7e]{1,128}\z/', $keys[0]), 422);

        return $keys[0];
    }

    private function outcome(array $outcome)
    {
        return response($outcome['body'], $outcome['status'], [
            'Content-Type' => 'application/json',
            'Cache-Control' => 'no-store',
            'Referrer-Policy' => 'no-referrer',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    public function index(Request $request, CoreIdentity $core, string $repository)
    {
        $actor = $this->actor($request, $core, $repository);

        return app(IssueList::class)->read($request, $actor, $repository);
    }

    public function assignees(Request $request, CoreIdentity $core, string $repository)
    {
        $actor = $this->actor($request, $core, $repository);

        return app(IssueAssignees::class)->read($request, $actor, $repository);
    }

    public function store(Request $request, CoreIdentity $core, string $repository)
    {
        $actor = $this->actor($request, $core, $repository);
        $key = $this->key($request);
        $input = app(IssueInput::class)->create($request);

        return $this->outcome(
            app(IssueCreate::class)->create($actor, $repository, $input, $key)
        );
    }

    public function update(Request $request, CoreIdentity $core, string $repository, string $issue)
    {
        $actor = $this->actor($request, $core, $repository);

        abort_unless(Uuid::isValid($issue) && (string) Uuid::fromString($issue) === $issue, 404);

        abort_unless(DB::table('issues')
            ->where('id', Uuid::fromString($issue)->getBytes())
            ->where('repository_id', Uuid::fromString($repository)->getBytes())
            ->exists(), 404);

        $key = $this->key($request);
        $input = app(IssueInput::class)->update($request);

        return $this->outcome(
            app(IssueUpdate::class)->update($actor, $repository, $issue, $input, $key)
        );
    }
}
