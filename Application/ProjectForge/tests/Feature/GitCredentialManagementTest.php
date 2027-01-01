<?php

namespace Tests\Feature;

use App\Identity\CoreIdentity;
use App\Models\IdentityActor;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Inertia\Testing\AssertableInertia as Assert;
use Ramsey\Uuid\Uuid;
use Tests\TestCase;

class GitCredentialManagementTest extends TestCase
{
    use DatabaseTransactions;

    private const PATH = '/identity/git-credentials';

    private function enable(bool $credentials = true): void
    {
        config(['identity.enabled' => true, 'identity.issuer' => 'https://core.invalid', 'git_authority.enabled' => $credentials]);
        Route::middleware('web')->group(base_path('routes/web.php'));
    }

    private function actor(): IdentityActor
    {
        return IdentityActor::query()->create([
            'id' => Uuid::uuid7()->getBytes(),
            'issuer' => config('identity.issuer'),
            'core_subject' => (string) Uuid::uuid7(),
            'active' => true,
        ]);
    }

    private function sessionFor(IdentityActor $actor): CoreIdentity
    {
        session()->invalidate();
        $this->withSession(['identity.actor' => (string) Uuid::fromBytes($actor->id)]);
        $this->withCookie(config('session.cookie'), session()->getId());
        $this->withCredentials();
        DB::table('identity_sessions')->insert([
            'session_hash' => hash('sha256', session()->getId(), true),
            'actor_id' => $actor->id,
            'expires_at' => now()->addMinutes(4),
            'access_token' => Crypt::encryptString('synthetic-browser-identity'),
        ]);

        $core = new class($actor->core_subject) extends CoreIdentity
        {
            public int $calls = 0;

            public int $status = 200;

            public int $issuanceCalls = 0;

            public int $accountCalls = 0;

            public function __construct(private string $subject) {}

            public function userInfo(string $token, ?string $expected = null): string
            {
                $this->calls++;
                abort_unless($token === 'synthetic-browser-identity' && $expected === $this->subject, 401);
                abort_unless($this->status === 200, $this->status);

                return $this->subject;
            }

            public function issuanceContext(string $access, string $subject): object
            {
                $this->issuanceCalls++;
                abort_unless($access === 'synthetic-browser-identity' && $subject === $this->subject, 403);

                return (object) ['generation' => 7];
            }

            public function accountStatus(string $subject, int $generation): void
            {
                $this->accountCalls++;
                abort_unless($subject === $this->subject && $generation === 7, 403);
                abort_unless($this->status === 200, $this->status);
            }
        };
        $this->app->instance(CoreIdentity::class, $core);

        return $core;
    }

    private function credential(IdentityActor $actor, string $access, Carbon $expiresAt, ?Carbon $revokedAt = null): array
    {
        $id = Uuid::uuid7();
        $createdAt = now()->subDays(2);
        DB::table('git_credentials')->insert([
            'id' => $id->getBytes(),
            'user_id' => $actor->id,
            'token_hash' => hash('sha256', 'synthetic-fixture-'.$id, true),
            'core_generation' => 19,
            'access' => $access,
            'created_at' => $createdAt,
            'expires_at' => $expiresAt,
            'revoked_at' => $revokedAt,
        ]);

        return [
            'id' => (string) $id,
            'access' => $access,
            'createdAt' => $createdAt->toIso8601String(),
            'expiresAt' => $expiresAt->toIso8601String(),
            'revokedAt' => $revokedAt?->toIso8601String(),
            'status' => $revokedAt !== null ? 'revoked' : ($expiresAt->isFuture() ? 'issued' : 'expired'),
        ];
    }

    private function listing(string $query = '')
    {
        return $this->get(self::PATH.$query, ['Accept' => 'application/json']);
    }

    public function test_list_requires_both_route_gates_and_a_receiving_browser_session(): void
    {
        $this->listing()->assertNotFound();
        $this->enable(false);
        $this->listing()->assertNotFound();
        $this->enable();
        $this->withHeader('Authorization', 'Bearer synthetic-not-a-browser-session');
        $this->listing()->assertUnauthorized()->assertJsonPath('error.code', 'invalid_identity');
    }

    public function test_metadata_list_is_owner_scoped_paginated_and_has_exact_safe_fields(): void
    {
        $this->freezeTime();
        try {
            $this->enable();
            $owner = $this->actor();
            $other = $this->actor();
            $this->credential($other, 'read', now()->addDay());
            $this->credential($other, 'write', now()->addDay());

            $expected = [
                $this->credential($owner, 'read', now()),
                $this->credential($owner, 'write', now()->subDay(), now()->subHour()),
            ];
            for ($i = 0; $i < 25; $i++) {
                $expected[] = $this->credential($owner, $i % 2 === 0 ? 'read' : 'write', now()->addDay());
            }
            usort($expected, fn ($left, $right) => strcmp($right['id'], $left['id']));
            $firstPage = array_slice($expected, 0, 25);
            $nextCursor = $firstPage[24]['id'];

            $core = $this->sessionFor($owner);
            $actorId = (string) Uuid::fromBytes($owner->id);
            $this->listing()->assertOk()->assertHeader('Cache-Control', 'no-store, private')
                ->assertHeader('Referrer-Policy', 'no-referrer')->assertExactJson([
                    'actorId' => $actorId,
                    'data' => $firstPage,
                    'nextCursor' => $nextCursor,
                ]);
            $this->listing('?cursor='.$nextCursor)->assertOk()->assertExactJson([
                'actorId' => $actorId, 'data' => array_slice($expected, 25), 'nextCursor' => null,
            ]);
            $this->listing('?cursor='.$expected[1]['id'])->assertOk()->assertExactJson([
                'actorId' => $actorId, 'data' => array_slice($expected, 2), 'nextCursor' => null,
            ]);
            $this->listing('?cursor='.$expected[26]['id'])->assertOk()->assertExactJson([
                'actorId' => $actorId, 'data' => [], 'nextCursor' => null,
            ]);
            $this->assertSame(4, $core->calls);
            $this->assertSame(0, $core->issuanceCalls);
            $this->assertSame(0, $core->accountCalls);
        } finally {
            $this->travelBack();
        }
    }

    public function test_cursor_and_body_are_bounded_and_do_not_accept_forged_identity_or_duplicate_query(): void
    {
        $this->enable();
        $core = $this->sessionFor($this->actor());
        $cursor = '018fff01-1234-7000-8000-000000000001';
        foreach ([
            '?actorId='.$cursor,
            '?limit=1000',
            '?cursor=',
            '?cursor[]=bad',
            '?cursor=not-a-uuid',
            '?cursor='.strtoupper($cursor),
            '?cursor=%20'.$cursor,
            '?cursor='.$cursor.'&cursor='.$cursor,
            '?cursor='.$cursor.'&userId='.$cursor,
        ] as $query) {
            $this->listing($query)->assertUnprocessable();
        }
        $this->call('GET', self::PATH, [], $this->prepareCookiesForJsonRequest(), [], [
            'CONTENT_TYPE' => 'application/json', 'HTTP_ACCEPT' => 'application/json',
        ], '{"actorId":"forged"}')->assertUnprocessable();
        $this->assertSame(0, $core->calls);
    }

    public function test_list_rechecks_current_core_and_denies_an_expired_session(): void
    {
        $this->enable();
        $actor = $this->actor();
        $core = $this->sessionFor($actor);
        $this->credential($actor, 'read', now()->addDay());
        $this->listing()->assertOk()->assertJsonCount(1, 'data');
        $core->status = 403;
        $this->listing()->assertForbidden()->assertJsonPath('error.code', 'forbidden')->assertJsonMissingPath('data');
        $core->status = 503;
        $this->listing()->assertStatus(503)->assertJsonPath('error.code', 'authority_unavailable')->assertJsonMissingPath('data')
            ->assertHeader('Cache-Control', 'no-store, private')->assertHeader('Referrer-Policy', 'no-referrer');
        $core->status = 200;
        DB::table('identity_sessions')->where('actor_id', $actor->id)->update(['expires_at' => now()->subSecond()]);
        $this->listing()->assertUnauthorized()->assertJsonMissingPath('data');
        $this->assertSame(3, $core->calls);
    }

    public function test_issue_keeps_one_time_contract_and_revoke_remains_owner_scoped(): void
    {
        $this->enable();
        $owner = $this->actor();
        $other = $this->actor();
        $core = $this->sessionFor($owner);
        $issued = $this->postJson(self::PATH, ['access' => 'write'])->assertCreated()
            ->assertHeader('Referrer-Policy', 'no-referrer');
        $data = $issued->json('data');
        $this->assertSame(['data'], array_keys($issued->json()));
        $this->assertSame(['id', 'token', 'expiresAt'], array_keys($data));
        $this->assertMatchesRegularExpression('/\A[a-f0-9]{64}\z/', $data['token']);
        $this->assertSame(1, $core->issuanceCalls);
        $this->assertSame(1, $core->accountCalls);
        $id = Uuid::fromString($data['id'])->getBytes();
        $this->assertSame(hash('sha256', $data['token'], true), DB::table('git_credentials')->where('id', $id)->value('token_hash'));

        $list = $this->listing()->assertOk()->assertJsonPath('data.0.id', $data['id'])
            ->assertJsonPath('data.0.status', 'issued')->assertJsonPath('data.0.access', 'write');
        $this->assertSame(['id', 'access', 'createdAt', 'expiresAt', 'revokedAt', 'status'], array_keys($list->json('data.0')));
        $this->assertStringNotContainsString($data['token'], $list->getContent());

        $this->sessionFor($other);
        $this->listing()->assertExactJson(['actorId' => (string) Uuid::fromBytes($other->id), 'data' => [], 'nextCursor' => null]);
        $this->listing('?cursor='.$data['id'])->assertExactJson(['actorId' => (string) Uuid::fromBytes($other->id), 'data' => [], 'nextCursor' => null]);
        $this->deleteJson(self::PATH.'/'.$data['id'])->assertNotFound();
        $this->assertNull(DB::table('git_credentials')->where('id', $id)->value('revoked_at'));

        $this->sessionFor($owner);
        $this->deleteJson(self::PATH.'/'.$data['id'])->assertNoContent();
        $this->listing()->assertOk()->assertJsonPath('data.0.id', $data['id'])->assertJsonPath('data.0.status', 'revoked');
        $this->assertNotNull(DB::table('git_credentials')->where('id', $id)->value('revoked_at'));
    }

    public function test_workspace_and_repository_detail_expose_only_the_feature_gate(): void
    {
        $this->enable(false);
        $actor = $this->actor();
        $this->sessionFor($actor);
        $repository = Uuid::uuid7();
        DB::table('repositories')->insert(['id' => $repository->getBytes(), 'owner_id' => $actor->id,
            'display_name' => 'Synthetic visible repository', 'storage_key' => (string) $repository, 'state' => 'active', 'created_at' => now(), 'updated_at' => now()]);
        DB::table('repository_grants')->insert(['repository_id' => $repository->getBytes(), 'user_id' => $actor->id, 'role' => 'owner']);
        $detail = '/workspace/repositories/'.$repository;

        foreach ([false, true] as $enabled) {
            config(['git_authority.enabled' => $enabled]);
            $this->get('/workspace')->assertInertia(fn (Assert $page) => $page->component('Workspace')
                ->where('actorId', (string) Uuid::fromBytes($actor->id))->where('gitCredentialsEnabled', $enabled));
            $this->get($detail)->assertInertia(fn (Assert $page) => $page->component('RepositoryDetail')
                ->where('gitCredentialsEnabled', $enabled)->missing('actorId'));
        }
    }
}
