<?php

namespace Tests\Feature;

use App\Identity\CoreIdentity;
use App\Models\IdentityActor;
use App\Services\GitAuthority;
use App\Services\RepositoryReadClient;
use GuzzleHttp\Client;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\Psr7\Response;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Inertia\Testing\AssertableInertia as Assert;
use Ramsey\Uuid\Uuid;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

class WorkspaceIdentityTest extends TestCase
{
    use DatabaseTransactions;

    private function enable(): void
    {
        config(['identity.enabled' => true, 'identity.issuer' => 'https://core.invalid',
            'identity.redirect' => 'https://forge.invalid/identity/callback',
            'identity.client_id' => '11111111-1111-4111-8111-111111111138',
            'identity.public_key' => 'not-used-by-user-info', 'identity.status_secret' => str_repeat('s', 64)]);
        Route::middleware('web')->group(base_path('routes/web.php'));
    }

    private function actor(): IdentityActor
    {
        $actor = new IdentityActor;
        $actor->id = Uuid::uuid7()->getBytes();
        $actor->issuer = config('identity.issuer');
        $actor->core_subject = (string) Uuid::uuid7();
        $actor->active = true;
        $actor->save();
        $this->withSession(['identity.actor' => (string) Uuid::fromBytes($actor->id)]);
        $this->withCookie(config('session.cookie'), session()->getId());
        $this->withCredentials();
        DB::table('identity_sessions')->insert(['session_hash' => hash('sha256', session()->getId(), true),
            'actor_id' => $actor->id, 'expires_at' => now()->addMinutes(4),
            'access_token' => Crypt::encryptString('synthetic-browser-access')]);

        return $actor;
    }

    private function authority(array $responses): MockHandler
    {
        $handler = new MockHandler($responses);
        $this->app->instance(CoreIdentity::class, new class($handler) extends CoreIdentity
        {
            public function __construct(private MockHandler $handler) {}

            public function client(): Client
            {
                return new Client(['handler' => $this->handler]);
            }
        });

        return $handler;
    }

    public function test_workspace_is_disabled_until_identity_is_configured(): void
    {
        $this->get('/workspace')->assertNotFound();
        $this->get('/')->assertInertia(fn (Assert $page) => $page->where('identityEnabled', false));
    }

    public function test_workspace_requires_a_receiving_session(): void
    {
        $this->enable();
        $this->getJson('/workspace')->assertUnauthorized()->assertJsonPath('error.code', 'invalid_identity');
    }

    public function test_workspace_rechecks_core_and_removes_a_session_after_revocation(): void
    {
        $this->enable();
        $actor = $this->actor();
        $handler = $this->authority([
            new Response(200, [], json_encode(['userId' => $actor->core_subject, 'active' => true, 'entitled' => true])),
            new Response(200, [], json_encode(['userId' => $actor->core_subject, 'active' => true, 'entitled' => false])),
        ]);
        $response = $this->get('/workspace')->assertOk()->assertInertia(fn (Assert $page) => $page
            ->component('Workspace')->where('appName', 'ProjectForge')->where('coreUrl', 'https://core.invalid'));
        $this->assertStringNotContainsString('synthetic-browser-access', $response->getContent());
        $this->assertStringNotContainsString($actor->core_subject, $response->getContent());
        $this->getJson('/workspace')->assertForbidden()->assertJsonPath('error.code', 'forbidden');
        $this->assertSame(0, $handler->count());
        $this->assertDatabaseMissing('identity_sessions', ['actor_id' => $actor->id]);
        $this->get('/workspace')->assertUnauthorized();
    }

    public function test_local_revocation_and_expiry_are_denied_before_contacting_core(): void
    {
        foreach (['inactive', 'expired', 'issuer'] as $case) {
            $this->enable();
            $actor = $this->actor();
            if ($case === 'expired') {
                DB::table('identity_sessions')->where('actor_id', $actor->id)->update(['expires_at' => now()->subSecond()]);
            } else {
                $actor->update($case === 'inactive' ? ['active' => false] : ['issuer' => 'https://other.invalid']);
            }
            $this->authority([]);
            $this->get('/workspace')->assertUnauthorized();
            $this->assertDatabaseMissing('identity_sessions', ['actor_id' => $actor->id]);
        }
    }

    public function test_unavailable_core_never_renders_the_workspace(): void
    {
        $this->enable();
        $actor = $this->actor();
        $this->authority([new Response(503)]);
        $this->getJson('/workspace')->assertStatus(503)->assertJsonPath('error.code', 'authority_unavailable');
        $this->assertDatabaseMissing('identity_sessions', ['actor_id' => $actor->id]);
    }

    private function repository(IdentityActor $actor, string $name, ?string $role = 'reader', string $state = 'active'): string
    {
        $id = Uuid::uuid7();
        DB::table('repositories')->insert(['id' => $id->getBytes(), 'owner_id' => $actor->id, 'display_name' => $name,
            'storage_key' => 'private-host-path-'.$id, 'state' => $state, 'created_at' => now(), 'updated_at' => now()]);
        if ($role !== null) {
            DB::table('repository_grants')->insert(['repository_id' => $id->getBytes(), 'user_id' => $actor->id, 'role' => $role]);
        }

        return (string) $id;
    }

    private function allow(IdentityActor $actor, int $requests = 1): void
    {
        $this->authority(array_fill(0, $requests, new Response(200, [], json_encode(['userId' => $actor->core_subject, 'active' => true, 'entitled' => true]))));
    }

    public function test_overview_exposes_only_current_permitted_active_repositories(): void
    {
        $this->enable();
        $actor = $this->actor();
        $visible = $this->repository($actor, 'Permitted project');
        $this->repository($actor, 'Hidden project', null);
        $this->repository($actor, 'Archived project', 'owner', 'archived');
        $this->repository($actor, 'Unknown grant', 'invalid');
        $other = new IdentityActor;
        $other->id = Uuid::uuid7()->getBytes();
        $other->issuer = config('identity.issuer');
        $other->core_subject = (string) Uuid::uuid7();
        $other->save();
        $this->repository($other, 'Other account project');
        $this->allow($actor, 2);
        $response = $this->get('/workspace')->assertOk()->assertInertia(fn (Assert $page) => $page
            ->has('repositories.data', 1)->where('repositories.data.0', ['id' => $visible, 'displayName' => 'Permitted project', 'role' => 'reader'])
            ->where('repositories.total', 1)->where('actorId', (string) Uuid::fromBytes($actor->id)));
        $this->assertStringNotContainsString('private-host-path', $response->getContent());
        DB::table('repository_grants')->where('repository_id', Uuid::fromString($visible)->getBytes())->delete();
        $this->get('/workspace')->assertInertia(fn (Assert $page) => $page->has('repositories.data', 0)->where('repositories.total', 0));
    }

    public function test_filter_pagination_and_no_matches_preserve_current_authority(): void
    {
        $this->enable();
        $actor = $this->actor();
        for ($i = 1; $i <= 27; $i++) {
            $this->repository($actor, sprintf('Project %02d', $i));
        }
        $this->repository($actor, 'Literal %_ match');
        $this->allow($actor, 5);
        $this->get('/workspace')->assertInertia(fn (Assert $page) => $page->has('repositories.data', 25)->where('repositories.total', 28));
        $this->get('/workspace?page=2')->assertInertia(fn (Assert $page) => $page->has('repositories.data', 3)->where('repositories.currentPage', 2));
        $this->get('/workspace?q=Project%2001')->assertInertia(fn (Assert $page) => $page->has('repositories.data', 1)->where('filters.q', 'Project 01'));
        $this->get('/workspace?q=%25_')->assertInertia(fn (Assert $page) => $page->has('repositories.data', 1)->where('repositories.data.0.displayName', 'Literal %_ match'));
        $this->get('/workspace?q=Missing')->assertInertia(fn (Assert $page) => $page->has('repositories.data', 0)->where('filters.q', 'Missing'));
    }

    public function test_browser_denied_and_unavailable_states_offer_safe_recovery(): void
    {
        $this->enable();
        $this->get('/workspace')->assertUnauthorized()->assertInertia(fn (Assert $page) => $page->component('WorkspaceAccess')->where('status', 401));
        $actor = $this->actor();
        $this->authority([new Response(503)]);
        $this->get('/workspace')->assertStatus(503)->assertInertia(fn (Assert $page) => $page->component('WorkspaceAccess')->where('status', 503)->has('correlationId'));
        $actor = $this->actor();
        $this->authority([new Response(200, [], json_encode(['userId' => $actor->core_subject, 'active' => false, 'entitled' => true]))]);
        $this->get('/workspace')->assertForbidden()->assertInertia(fn (Assert $page) => $page->component('WorkspaceAccess')->where('status', 403));
    }

    public function test_repository_detail_requires_identity(): void
    {
        $repository = (string) Uuid::uuid7();

        $this->get("/workspace/repositories/{$repository}")
            ->assertNotFound();

        $this->enable();

        $this->get("/workspace/repositories/{$repository}", ['Accept' => 'application/json'])
            ->assertUnauthorized();
    }

    public function test_repository_detail_exposes_only_authorized_metadata(): void
    {
        $this->enable();
        $actor = $this->actor();

        $repository = $this->repository(
            $actor,
            'Authorized repository',
            'reader'
        );

        $this->allow($actor);

        $response = $this->get("/workspace/repositories/{$repository}")
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('RepositoryDetail')
                ->where('repository.id', $repository)
                ->where('repository.displayName', 'Authorized repository')
                ->where('repository.role', 'reader'));

        $this->assertStringNotContainsString(
            'private-host-path',
            $response->getContent()
        );

        $this->assertStringNotContainsString(
            'synthetic-browser-access',
            $response->getContent()
        );
    }

    public function test_repository_detail_rejects_missing_grants_and_archived_repositories(): void
    {
        $this->enable();
        $actor = $this->actor();

        $hidden = $this->repository($actor, 'Hidden', null);
        $archived = $this->repository(
            $actor,
            'Archived',
            'owner',
            'archived'
        );

        $this->allow($actor, 4);

        foreach ([
            $hidden,
            $archived,
            (string) Uuid::uuid7(),
            'invalid-uuid',
        ] as $repository) {
            $this->get("/workspace/repositories/{$repository}", ['Accept' => 'application/json'])
                ->assertNotFound();
        }
    }

    public function test_repository_detail_rechecks_revoked_grants(): void
    {
        $this->enable();
        $actor = $this->actor();

        $repository = $this->repository(
            $actor,
            'Revocable repository'
        );

        $this->allow($actor, 2);

        $this->get("/workspace/repositories/{$repository}")
            ->assertOk();

        DB::table('repository_grants')
            ->where(
                'repository_id',
                Uuid::fromString($repository)->getBytes()
            )
            ->where('user_id', $actor->id)
            ->delete();

        $this->get("/workspace/repositories/{$repository}", ['Accept' => 'application/json'])
            ->assertNotFound();
    }

    public function test_repository_detail_rejects_revoked_core_identity(): void
    {
        $this->enable();
        $actor = $this->actor();

        $repository = $this->repository(
            $actor,
            'Protected repository'
        );

        $this->authority([
            new Response(200, [], json_encode([
                'userId' => $actor->core_subject,
                'active' => true,
                'entitled' => false,
            ])),
        ]);

        $this->get("/workspace/repositories/{$repository}", ['Accept' => 'application/json'])
            ->assertForbidden();

        $this->assertDatabaseMissing(
            'identity_sessions',
            ['actor_id' => $actor->id]
        );
    }

    public function test_repository_detail_rejects_unavailable_core(): void
    {
        $this->enable();
        $actor = $this->actor();

        $repository = $this->repository(
            $actor,
            'Protected repository'
        );

        $this->authority([new Response(503)]);

        $this->get("/workspace/repositories/{$repository}", ['Accept' => 'application/json'])
            ->assertStatus(503);
    }

    public function test_browser_content_requires_identity(): void
    {
        $this->enable();

        $repository = (string) Uuid::uuid7();

        $this->get(
            "/workspace/repositories/{$repository}/content/files",
            ['Accept' => 'application/json']
        )->assertUnauthorized();
    }

    public function test_browser_content_rejects_missing_repository_grant(): void
    {
        $this->enable();

        config(['repository_read.enabled' => true]);

        $actor = $this->actor();
        $repository = $this->repository($actor, 'Hidden content', null);

        $this->allow($actor);

        $this->get(
            "/workspace/repositories/{$repository}/content/files",
            ['Accept' => 'application/json']
        )->assertNotFound();
    }

    public function test_browser_content_respects_disabled_read_feature(): void
    {
        $this->enable();

        config(['repository_read.enabled' => false]);

        $actor = $this->actor();
        $repository = $this->repository($actor, 'Disabled content', 'reader');

        $this->allow($actor);

        $this->get(
            "/workspace/repositories/{$repository}/content/files",
            ['Accept' => 'application/json']
        )->assertStatus(503);
    }

    public function test_browser_content_requires_valid_revision(): void
    {
        $this->enable();

        config(['repository_read.enabled' => true]);

        $actor = $this->actor();
        $repository = $this->repository($actor, 'Revision validation', 'reader');

        $this->allow($actor, 2);

        $this->get(
            "/workspace/repositories/{$repository}/content/files",
            ['Accept' => 'application/json']
        )->assertStatus(422);

        $this->get(
            "/workspace/repositories/{$repository}/content/history?revision=main",
            ['Accept' => 'application/json']
        )->assertStatus(422);
    }

    public function test_browser_content_rejects_unsupported_operation(): void
    {
        $this->enable();

        $repository = (string) Uuid::uuid7();

        $this->get(
            "/workspace/repositories/{$repository}/content/delete",
            ['Accept' => 'application/json']
        )->assertNotFound();
    }

    public function test_browser_refs_return_authorized_references(): void
    {
        $this->enable();
        config(['repository_read.enabled' => true]);

        $actor = $this->actor();
        $repository = $this->repository($actor, 'Reference repository', 'reader');
        $this->allow($actor);

        $revision = str_repeat('a', 40);

        $data = [
            'repositoryId' => $repository,
            'defaultBranch' => 'develop',
            'defaultRevision' => $revision,
            'branches' => [
                ['name' => 'develop', 'revision' => $revision],
            ],
            'tags' => [],
        ];

        $this->mock(RepositoryReadClient::class, function ($mock) use ($repository, $data) {
            $mock->shouldReceive('read')
                ->once()
                ->withArgs(fn ($actor, $id, $parameters, $position) => $id === $repository
                    && $parameters === [
                        'operation' => 'refs',
                        'revision' => '',
                        'path' => '',
                        'limit' => 100,
                    ]
                    && $position === null
                )
                ->andReturn(['data' => $data, 'position' => null]);
        });

        $this->get("/workspace/repositories/{$repository}/content/refs", [
            'Accept' => 'application/json',
        ])->assertOk()
            ->assertExactJson(['data' => $data, 'nextCursor' => null])
            ->assertHeader('Referrer-Policy', 'no-referrer')
            ->assertHeader('X-Content-Type-Options', 'nosniff');
    }

    public function test_browser_refs_reject_unexpected_query_parameters(): void
    {
        $this->enable();
        config(['repository_read.enabled' => true]);

        $actor = $this->actor();
        $repository = $this->repository($actor, 'Reference repository', 'reader');
        $this->allow($actor);

        $this->mock(RepositoryReadClient::class, function ($mock) {
            $mock->shouldNotReceive('read');
        });

        $this->get("/workspace/repositories/{$repository}/content/refs?revision=main", [
            'Accept' => 'application/json',
        ])->assertStatus(422);
    }

    public function test_browser_refs_reject_missing_repository_grant(): void
    {
        $this->enable();
        config(['repository_read.enabled' => true]);

        $actor = $this->actor();
        $repository = $this->repository($actor, 'Private repository', null);
        $this->allow($actor);

        $this->mock(RepositoryReadClient::class, function ($mock) {
            $mock->shouldNotReceive('read');
        });

        $this->get("/workspace/repositories/{$repository}/content/refs", [
            'Accept' => 'application/json',
        ])->assertNotFound();
    }

    public function test_browser_refs_recheck_revoked_grants(): void
    {
        $this->enable();
        config(['repository_read.enabled' => true]);

        $actor = $this->actor();
        $repository = $this->repository($actor, 'Revoked repository', 'reader');
        $this->allow($actor, 2);

        $data = [
            'repositoryId' => $repository,
            'defaultBranch' => 'main',
            'defaultRevision' => null,
            'branches' => [],
            'tags' => [],
        ];

        $this->mock(RepositoryReadClient::class, function ($mock) use ($data) {
            $mock->shouldReceive('read')
                ->once()
                ->andReturn(['data' => $data, 'position' => null]);
        });

        $url = "/workspace/repositories/{$repository}/content/refs";
        $headers = ['Accept' => 'application/json'];

        $this->get($url, $headers)->assertOk();

        DB::table('repository_grants')
            ->where('repository_id', Uuid::fromString($repository)->getBytes())
            ->where('user_id', $actor->id)
            ->delete();

        $this->get($url, $headers)->assertNotFound();
    }

    public function test_browser_issues_require_identity(): void
    {
        $this->enable();
        $repository = (string) Uuid::uuid7();

        $this->get("/workspace/repositories/{$repository}/issues", [
            'Accept' => 'application/json',
        ])->assertUnauthorized();
    }

    public function test_browser_issues_support_creation_and_listing(): void
    {
        $this->enable();
        $actor = $this->actor();
        $repository = $this->repository($actor, 'Issue repository', 'writer');
        $this->allow($actor, 2);

        $url = "/workspace/repositories/{$repository}/issues";

        $created = $this->postJson($url, [
            'title' => 'Implement repository interface',
            'body' => 'Browser integration test',
            'priority' => 'high',
        ], [
            'Idempotency-Key' => 'browser-create-1',
        ])->assertCreated();

        $created->assertJsonPath('data.version', 1)
            ->assertJsonPath('data.state', 'todo')
            ->assertJsonPath('data.priority', 'high');

        $this->get($url, ['Accept' => 'application/json'])
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $created->json('data.id'));
    }

    public function test_membership_is_owner_only_and_cannot_escalate_or_leak_repositories(): void
    {
        $this->enable();
        $unknown = (string) Uuid::uuid7();
        $headers = ['Accept' => 'application/json'];
        $this->get("/workspace/repositories/{$unknown}/members", $headers)->assertUnauthorized();
        $actor = $this->actor();
        $reader = $this->repository($actor, 'Readable', 'reader');
        $writer = $this->repository($actor, 'Writable', 'writer');
        $hidden = $this->repository($actor, 'Hidden', null);
        $archived = $this->repository($actor, 'Archived', 'owner', 'archived');
        $owner = $this->repository($actor, 'Owned', 'owner');
        $other = IdentityActor::query()->create([
            'id' => Uuid::uuid7()->getBytes(), 'issuer' => $actor->issuer,
            'core_subject' => (string) Uuid::uuid7(), 'active' => true,
        ]);
        $otherId = (string) Uuid::fromBytes($other->id);
        $this->allow($actor, 14);
        foreach ([$reader, $writer, $hidden, $archived] as $repo) {
            $status = in_array($repo, [$reader, $writer], true) ? 403 : 404;
            $url = "/workspace/repositories/{$repo}/members";
            $this->get($url, $headers)->assertStatus($status);
            $this->patchJson($url.'/'.$otherId, ['expectedVersion' => 1, 'role' => 'writer'])->assertStatus($status);
        }
        $url = "/workspace/repositories/{$owner}/members";
        $selfId = (string) Uuid::fromBytes($actor->id);
        $this->patchJson($url.'/'.$selfId, ['expectedVersion' => 1, 'role' => null])->assertForbidden();
        $this->patchJson($url.'/'.$otherId, ['expectedVersion' => 1, 'role' => 'owner'])->assertUnprocessable();
        $this->patchJson($url.'/'.$otherId, ['expectedVersion' => 1, 'role' => ['reader']])->assertUnprocessable();
        $this->patchJson($url.'/'.$otherId, ['expectedVersion' => '1', 'role' => 'reader'])->assertUnprocessable();
        $this->call('PATCH', $url.'/'.$otherId, [], $this->prepareCookiesForJsonRequest(), [], [
            'CONTENT_TYPE' => 'application/json', 'HTTP_ACCEPT' => 'application/json',
        ], '{"expectedVersion":1,"role":"reader","role":"writer"}')->assertUnprocessable();
        // An owner role alone is not sufficient if it is not the repository's recorded owner.
        DB::table('repositories')->where('id', Uuid::fromString($owner)->getBytes())->update(['owner_id' => $other->id]);
        $this->get($url, $headers)->assertForbidden();
        $this->assertDatabaseCount('repository_grant_events', 0);
    }

    public function test_membership_revocation_of_core_entitlement_prevents_mutation(): void
    {
        $this->enable();
        $actor = $this->actor();
        $repository = $this->repository($actor, 'Owned', 'owner');
        $member = IdentityActor::query()->create([
            'id' => Uuid::uuid7()->getBytes(), 'issuer' => $actor->issuer,
            'core_subject' => (string) Uuid::uuid7(), 'active' => true,
        ]);
        $this->authority([
            new Response(200, [], json_encode(['userId' => $actor->core_subject, 'active' => true, 'entitled' => true])),
            new Response(200, [], json_encode(['userId' => $actor->core_subject, 'active' => true, 'entitled' => false])),
        ]);
        $url = "/workspace/repositories/{$repository}/members";
        $this->get($url, ['Accept' => 'application/json'])->assertOk();
        $this->patchJson($url.'/'.Uuid::fromBytes($member->id), ['expectedVersion' => 1, 'role' => 'writer'])->assertForbidden();
        $this->assertDatabaseMissing('identity_sessions', ['actor_id' => $actor->id]);
        $this->assertDatabaseMissing('repository_grants', ['repository_id' => Uuid::fromString($repository)->getBytes(), 'user_id' => $member->id]);
        $this->assertDatabaseCount('repository_grant_events', 0);
    }

    public function test_member_changes_are_versioned_attributable_and_change_real_authority(): void
    {
        $this->enable();
        $actor = $this->actor();
        $repository = $this->repository($actor, 'Owned', 'owner');
        $bytes = Uuid::fromString($repository)->getBytes();
        $member = IdentityActor::query()->create([
            'id' => Uuid::uuid7()->getBytes(), 'issuer' => $actor->issuer,
            'core_subject' => (string) Uuid::uuid7(), 'active' => true,
        ]);
        $id = (string) Uuid::fromBytes($member->id);
        $url = "/workspace/repositories/{$repository}/members";
        $this->allow($actor, 9);
        $response = $this->get($url, ['Accept' => 'application/json'])->assertOk()
            ->assertJsonPath('version', 1)->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.role', 'owner')->assertJsonPath('data.0.isSelf', true);
        $this->assertStringContainsString('no-store', $response->headers->get('Cache-Control'));
        $this->assertStringNotContainsString($actor->core_subject, $response->getContent());

        $this->patchJson($url.'/'.$id, ['expectedVersion' => 1, 'role' => 'reader'])
            ->assertOk()->assertJsonPath('data.version', 2)->assertJsonPath('data.role', 'reader');
        $this->patchJson($url.'/'.$id, ['expectedVersion' => 1, 'role' => 'writer'])
            ->assertConflict()->assertJsonPath('error.code', 'version_conflict');
        $this->patchJson($url.'/'.$id, ['expectedVersion' => 2, 'role' => 'reader'])
            ->assertOk()->assertJsonPath('data.version', 2);
        $this->assertDatabaseCount('repository_grant_events', 1);

        $authority = app(GitAuthority::class);
        $pat = $authority->issue($member, 1, 'write');
        $core = \Mockery::mock(CoreIdentity::class);
        $core->shouldReceive('accountStatus')->with($member->core_subject, 1)->twice();
        $authority->authorize($pat['token'], $repository, 'read', $core);
        $denied = function (string $operation) use ($authority, $pat, $repository, $core) {
            try {
                $authority->authorize($pat['token'], $repository, $operation, $core);
                $this->fail('Current grant must deny this Git admission.');
            } catch (HttpException $e) {
                $this->assertSame(403, $e->getStatusCode());
            }
        };
        $denied('write');
        $this->patchJson($url.'/'.$id, ['expectedVersion' => 2, 'role' => 'writer'])
            ->assertOk()->assertJsonPath('data.version', 3);
        $authority->authorize($pat['token'], $repository, 'write', $core);

        $issue = $this->postJson("/workspace/repositories/{$repository}/issues", [
            'title' => 'Preserved assignment', 'body' => '', 'assigneeId' => $id,
        ], ['Idempotency-Key' => 'membership-assignment'])->assertCreated();
        $this->patchJson($url.'/'.$id, ['expectedVersion' => 3, 'role' => null])
            ->assertOk()->assertJsonPath('data.version', 4)->assertJsonPath('data.role', null);
        $denied('read');
        $denied('write');
        $this->get($url, ['Accept' => 'application/json'])->assertOk()->assertJsonCount(1, 'data');
        $this->get("/workspace/repositories/{$repository}/issue-assignees", ['Accept' => 'application/json'])
            ->assertOk()->assertJsonMissing(['id' => $id]);
        $this->assertDatabaseHas('issues', ['id' => Uuid::fromString($issue->json('data.id'))->getBytes(), 'assignee_id' => $member->id]);
        $this->assertDatabaseMissing('repository_grants', ['repository_id' => $bytes, 'user_id' => $member->id]);
        $events = DB::table('repository_grant_events')->where('repository_id', $bytes)->orderBy('version')->get();
        $this->assertSame(3, $events->count());
        $this->assertSame([2, 3, 4], $events->pluck('version')->map(fn ($v) => (int) $v)->all());
        $this->assertSame([null, 'reader', 'writer'], $events->pluck('from_role')->all());
        $this->assertSame(['reader', 'writer', null], $events->pluck('to_role')->all());
        foreach ($events as $event) {
            $this->assertSame($actor->id, $event->actor_id);
            $this->assertSame($member->id, $event->member_id);
        }
    }

    public function test_membership_discovery_is_bounded_and_inactive_members_can_only_be_removed(): void
    {
        $this->enable();
        $actor = $this->actor();
        $repository = $this->repository($actor, 'Owned', 'owner');
        $bytes = Uuid::fromString($repository)->getBytes();
        $inactive = IdentityActor::query()->create([
            'id' => Uuid::uuid7()->getBytes(), 'issuer' => $actor->issuer,
            'core_subject' => (string) Uuid::uuid7(), 'active' => false,
        ]);
        $foreign = IdentityActor::query()->create([
            'id' => Uuid::uuid7()->getBytes(), 'issuer' => 'https://other.invalid',
            'core_subject' => (string) Uuid::uuid7(), 'active' => true,
        ]);
        DB::table('repository_grants')->insert(['repository_id' => $bytes, 'user_id' => $inactive->id, 'role' => 'reader']);
        for ($i = 0; $i < 100; $i++) {
            $id = Uuid::uuid7()->getBytes();
            IdentityActor::query()->create(['id' => $id, 'issuer' => $actor->issuer, 'core_subject' => (string) Uuid::uuid7(), 'active' => true]);
            DB::table('repository_grants')->insert(['repository_id' => $bytes, 'user_id' => $id, 'role' => 'reader']);
        }
        $url = "/workspace/repositories/{$repository}/members";
        $this->allow($actor, 9);
        $first = $this->get($url, ['Accept' => 'application/json'])->assertOk()->assertJsonCount(100, 'data');
        $this->assertNotNull($first->json('nextCursor'));
        $next = $url.'?cursor='.$first->json('nextCursor').'&version=1';
        $last = $this->get($next, ['Accept' => 'application/json'])->assertOk()->assertJsonCount(2, 'data')->assertJsonPath('nextCursor', null);
        $all = array_merge($first->json('data'), $last->json('data'));
        $this->assertCount(102, array_unique(array_column($all, 'id')));
        foreach ($all as $projection) {
            $this->assertSame(['id', 'role', 'active', 'isSelf'], array_keys($projection));
        }
        $this->assertContains(['id' => (string) Uuid::fromBytes($inactive->id), 'role' => 'reader', 'active' => false, 'isSelf' => false], $all);
        $this->get($url.'?cursor=invalid&version=1', ['Accept' => 'application/json'])->assertUnprocessable();
        $this->get($url.'?cursor='.$first->json('nextCursor'), ['Accept' => 'application/json'])->assertUnprocessable();
        $this->patchJson($url.'/'.Uuid::fromBytes($foreign->id), ['expectedVersion' => 1, 'role' => 'reader'])->assertUnprocessable();
        $this->patchJson($url.'/'.Uuid::fromBytes($inactive->id), ['expectedVersion' => 1, 'role' => 'writer'])->assertUnprocessable();
        $this->patchJson($url.'/'.Uuid::fromBytes($inactive->id), ['expectedVersion' => 1, 'role' => null])->assertOk()->assertJsonPath('data.version', 2);
        $this->get($next, ['Accept' => 'application/json'])->assertConflict();
        $this->assertDatabaseCount('repository_grant_events', 1);
    }

    public function test_browser_assignee_picker_requires_current_write_authority(): void
    {
        $this->enable();
        $repository = (string) Uuid::uuid7();
        $this->get("/workspace/repositories/{$repository}/issue-assignees", ['Accept' => 'application/json'])->assertUnauthorized();

        $actor = $this->actor();
        $reader = $this->repository($actor, 'Readable only', 'reader');
        $writer = $this->repository($actor, 'Writable', 'writer');
        $hidden = $this->repository($actor, 'Hidden', null);
        $archived = $this->repository($actor, 'Archived', 'owner', 'archived');
        $this->allow($actor, 5);

        $this->get("/workspace/repositories/{$reader}/issue-assignees", ['Accept' => 'application/json'])->assertForbidden();
        $this->get("/workspace/repositories/{$hidden}/issue-assignees", ['Accept' => 'application/json'])->assertNotFound();
        $this->get("/workspace/repositories/{$archived}/issue-assignees", ['Accept' => 'application/json'])->assertNotFound();
        $url = "/workspace/repositories/{$writer}/issue-assignees";
        $this->get($url, ['Accept' => 'application/json'])->assertOk()->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.isSelf', true);
        DB::table('repository_grants')->where('repository_id', Uuid::fromString($writer)->getBytes())
            ->where('user_id', $actor->id)->delete();
        $this->get($url, ['Accept' => 'application/json'])->assertNotFound();
    }

    public function test_browser_assignee_picker_pages_only_eligible_local_members(): void
    {
        $this->enable();
        $actor = $this->actor();
        $repository = $this->repository($actor, 'Assignable repository', 'owner');
        $bytes = Uuid::fromString($repository)->getBytes();
        $members = [(string) Uuid::fromBytes($actor->id) => 'owner'];

        foreach ([
            ['reader', true, $actor->issuer, true],
            ['writer', true, $actor->issuer, true],
            ['owner', false, $actor->issuer, true],
            ['writer', true, 'https://other.invalid', true],
            ['writer', true, $actor->issuer, false],
            ['invalid', true, $actor->issuer, true],
        ] as [$role, $active, $issuer, $granted]) {
            $id = Uuid::uuid7();
            IdentityActor::query()->create([
                'id' => $id->getBytes(), 'issuer' => $issuer,
                'core_subject' => (string) Uuid::uuid7(), 'active' => $active,
            ]);
            if ($granted) {
                DB::table('repository_grants')->insert([
                    'repository_id' => $bytes, 'user_id' => $id->getBytes(), 'role' => $role,
                ]);
            }
            if ($granted && $active && $issuer === $actor->issuer && in_array($role, ['reader', 'writer'], true)) {
                $members[(string) $id] = $role;
            }
        }

        $this->allow($actor, 6);
        $url = "/workspace/repositories/{$repository}/issue-assignees";
        $first = $this->get($url.'?limit=2', ['Accept' => 'application/json'])->assertOk()->assertJsonCount(2, 'data');
        $this->assertStringContainsString('no-store', $first->headers->get('Cache-Control'));
        $cursor = $first->json('nextCursor');
        $this->assertIsString($cursor);
        $last = $this->get($url.'?limit=2&cursor='.$cursor, ['Accept' => 'application/json'])
            ->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('nextCursor', null);
        $actual = [];
        foreach (array_merge($first->json('data'), $last->json('data')) as $item) {
            $this->assertSame(['id', 'role', 'isSelf'], array_keys($item));
            $this->assertArrayNotHasKey($item['id'], $actual);
            $actual[$item['id']] = $item['role'];
            $this->assertSame($item['id'] === (string) Uuid::fromBytes($actor->id), $item['isSelf']);
        }
        ksort($members);
        ksort($actual);
        $this->assertSame($members, $actual);

        $this->get($url.'?limit=101', ['Accept' => 'application/json'])->assertUnprocessable();
        $this->get($url.'?cursor=not-a-uuid', ['Accept' => 'application/json'])->assertUnprocessable();
        $this->get($url.'?unexpected=1', ['Accept' => 'application/json'])->assertUnprocessable();

        $revoked = array_key_first(array_filter($members, fn ($role) => $role === 'reader'));
        DB::table('repository_grants')->where('repository_id', $bytes)
            ->where('user_id', Uuid::fromString($revoked)->getBytes())->delete();
        $this->get($url, ['Accept' => 'application/json'])->assertOk()->assertJsonCount(2, 'data')
            ->assertJsonMissing(['id' => $revoked]);
    }

    public function test_browser_issue_rejects_revoked_assignee_and_allows_explicit_recovery(): void
    {
        $this->enable();
        $actor = $this->actor();
        $repository = $this->repository($actor, 'Assignable issue', 'writer');
        $member = IdentityActor::query()->create([
            'id' => Uuid::uuid7()->getBytes(), 'issuer' => $actor->issuer,
            'core_subject' => (string) Uuid::uuid7(), 'active' => true,
        ]);
        $bytes = Uuid::fromString($repository)->getBytes();
        $memberId = (string) Uuid::fromBytes($member->id);
        DB::table('repository_grants')->insert([
            'repository_id' => $bytes, 'user_id' => $member->id, 'role' => 'reader',
        ]);
        $this->allow($actor, 4);
        $url = "/workspace/repositories/{$repository}/issues";
        $created = $this->postJson($url, [
            'title' => 'Assigned work', 'body' => '', 'assigneeId' => $memberId,
        ], ['Idempotency-Key' => 'assign-member'])->assertCreated()->assertJsonPath('data.assigneeId', $memberId);
        $issueUrl = $url.'/'.$created->json('data.id');
        DB::table('repository_grants')->where('repository_id', $bytes)->where('user_id', $member->id)->delete();

        $this->postJson($url, [
            'title' => 'Revoked assignment', 'body' => '', 'assigneeId' => $memberId,
        ], ['Idempotency-Key' => 'revoked-create'])->assertUnprocessable();
        $this->patchJson($issueUrl, [
            'expectedVersion' => 1, 'state' => 'in_progress',
        ], ['Idempotency-Key' => 'revoked-move'])->assertUnprocessable();
        $this->patchJson($issueUrl, [
            'expectedVersion' => 1, 'assigneeId' => null, 'state' => 'in_progress',
        ], ['Idempotency-Key' => 'clear-and-move'])->assertOk()
            ->assertJsonPath('data.assigneeId', null)->assertJsonPath('data.state', 'in_progress')
            ->assertJsonPath('data.version', 2);
        $this->assertDatabaseCount('issues', 1);
        $this->assertDatabaseCount('issue_events', 2);
    }

    public function test_browser_issue_creation_is_idempotent(): void
    {
        $this->enable();
        $actor = $this->actor();
        $repository = $this->repository($actor, 'Idempotency repository', 'writer');
        $this->allow($actor, 3);

        $url = "/workspace/repositories/{$repository}/issues";
        $headers = ['Idempotency-Key' => 'browser-retry'];
        $payload = ['title' => 'Original', 'body' => ''];

        $first = $this->postJson($url, $payload, $headers)
            ->assertCreated();

        $retry = $this->postJson($url, $payload, $headers)
            ->assertCreated();

        $this->assertSame($first->getContent(), $retry->getContent());

        $this->postJson($url, [
            'title' => 'Changed',
            'body' => '',
        ], $headers)->assertConflict()
            ->assertJsonPath('error.code', 'idempotency_conflict');

        $this->assertDatabaseCount('issues', 1);
        $this->assertDatabaseCount('issue_events', 1);
    }

    public function test_browser_issue_reader_cannot_create(): void
    {
        $this->enable();
        $actor = $this->actor();
        $repository = $this->repository($actor, 'Read-only repository', 'reader');
        $this->allow($actor);

        $this->postJson("/workspace/repositories/{$repository}/issues", [
            'title' => 'Forbidden creation',
            'body' => '',
        ], [
            'Idempotency-Key' => 'reader-create',
        ])->assertForbidden();

        $this->assertDatabaseCount('issues', 0);
    }

    public function test_browser_issues_recheck_revoked_grants(): void
    {
        $this->enable();
        $actor = $this->actor();
        $repository = $this->repository($actor, 'Revocable issues', 'writer');
        $this->allow($actor, 2);

        $url = "/workspace/repositories/{$repository}/issues";
        $headers = ['Accept' => 'application/json'];

        $this->get($url, $headers)->assertOk();

        DB::table('repository_grants')
            ->where('repository_id', Uuid::fromString($repository)->getBytes())
            ->where('user_id', $actor->id)
            ->delete();

        $this->get($url, $headers)->assertNotFound();
    }

    public function test_browser_issue_move_enforces_version_conflicts(): void
    {
        $this->enable();
        $actor = $this->actor();
        $repository = $this->repository($actor, 'Kanban repository', 'writer');
        $this->allow($actor, 3);

        $url = "/workspace/repositories/{$repository}/issues";

        $created = $this->postJson($url, [
            'title' => 'Kanban task',
            'body' => '',
            'assigneeId' => (string) Uuid::fromBytes($actor->id),
            'priority' => 'high',
            'dueDate' => '2030-01-02',
            'dueTimezone' => 'Europe/Berlin',
        ], [
            'Idempotency-Key' => 'kanban-create',
        ])->assertCreated();

        $issue = $created->json('data.id');
        $issueUrl = "{$url}/{$issue}";

        $this->patchJson($issueUrl, [
            'expectedVersion' => 1,
            'state' => 'in_progress',
        ], [
            'Idempotency-Key' => 'kanban-move',
        ])->assertOk()
            ->assertJsonPath('data.state', 'in_progress')
            ->assertJsonPath('data.version', 2)
            ->assertJsonPath('data.assigneeId', (string) Uuid::fromBytes($actor->id))
            ->assertJsonPath('data.priority', 'high')
            ->assertJsonPath('data.dueDate', '2030-01-02')
            ->assertJsonPath('data.dueTimezone', 'Europe/Berlin');

        $this->patchJson($issueUrl, [
            'expectedVersion' => 1,
            'state' => 'done',
        ], [
            'Idempotency-Key' => 'kanban-stale',
        ])->assertConflict()
            ->assertJsonPath('error.code', 'version_conflict');

        $this->assertDatabaseCount('issue_events', 2);
    }

    public function test_browser_issue_rejects_cross_repository_updates(): void
    {
        $this->enable();
        $actor = $this->actor();

        $first = $this->repository($actor, 'First repository', 'writer');
        $second = $this->repository($actor, 'Second repository', 'writer');

        $this->allow($actor, 2);

        $created = $this->postJson("/workspace/repositories/{$first}/issues", [
            'title' => 'Protected issue',
            'body' => '',
        ], [
            'Idempotency-Key' => 'cross-repo-create',
        ])->assertCreated();

        $issue = $created->json('data.id');

        $this->patchJson("/workspace/repositories/{$second}/issues/{$issue}", [
            'expectedVersion' => 1,
            'state' => 'done',
        ], [
            'Idempotency-Key' => 'cross-repo-update',
        ])->assertNotFound();

        $this->assertDatabaseCount('issue_events', 1);
    }
}
