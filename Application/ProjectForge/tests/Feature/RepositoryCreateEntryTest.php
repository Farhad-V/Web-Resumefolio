<?php

namespace Tests\Feature;

use App\Identity\CoreIdentity;
use App\Models\IdentityActor;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Inertia\Testing\AssertableInertia;
use Ramsey\Uuid\Uuid;
use Tests\TestCase;

class RepositoryCreateEntryTest extends TestCase
{
    use DatabaseTransactions;

    private function enable(): void
    {
        config(['identity.enabled' => true, 'repository_provisioning.enabled' => true, 'identity.issuer' => 'https://core.invalid']);
        Route::middleware('web')->group(base_path('routes/web.php'));
    }

    private function actor(): array
    {
        session()->invalidate();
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
            'actor_id' => $actor->id, 'expires_at' => now()->addMinutes(4), 'access_token' => Crypt::encryptString('synthetic-browser-access')]);
        $core = new class extends CoreIdentity
        {
            public int $status = 200;

            public int $contextCalls = 0;

            public int $statusCalls = 0;

            public function userInfo(string $token, ?string $expected = null): string
            {
                abort_unless($this->status === 200, $this->status);

                return $expected ?? '';
            }

            public function issuanceContext(string $access, string $subject): object
            {
                $this->contextCalls++;

                return (object) ['generation' => 1];
            }

            public function accountStatus(string $subject, int $generation): void
            {
                $this->statusCalls++;
                abort_unless($this->status === 200, $this->status);
            }
        };
        $this->app->instance(CoreIdentity::class, $core);

        return [$actor, $core];
    }

    private function create(array $data, string $key = 'entry-request-0001')
    {
        return $this->postJson('/workspace/repositories', $data, ['Idempotency-Key' => $key]);
    }

    public function test_creation_is_disabled_by_default_and_bearer_is_not_a_browser_session(): void
    {
        $this->postJson('/workspace/repositories', ['displayName' => 'Demo'])->assertNotFound();
        $this->enable();
        $this->withHeader('Authorization', 'Bearer synthetic-issue-write-token');
        $this->create(['displayName' => 'Demo'])->assertUnauthorized()->assertJsonPath('error.code', 'invalid_identity');
    }

    public function test_pending_creation_replay_and_owner_status_hide_storage_and_credentials(): void
    {
        $this->enable();
        [$actor,$core] = $this->actor();
        $first = $this->create(['displayName' => ' Demo '])->assertStatus(202)->assertJsonStructure(['data' => ['id', 'state']])
            ->assertJsonPath('data.state', 'provisioning')->assertHeader('Referrer-Policy', 'no-referrer');
        $id = $first->json('data.id');
        $this->create(['displayName' => 'Demo'])->assertStatus(202)->assertJsonPath('data.id', $id);
        $this->create(['displayName' => 'Other'])->assertConflict();
        $this->get('/workspace/repositories/'.$id.'/provisioning', ['Accept' => 'application/json'])->assertOk()
            ->assertExactJson(['data' => ['id' => $id, 'displayName' => 'Demo', 'state' => 'provisioning']]);
        $this->assertSame(3, $core->contextCalls);
        $this->assertSame(3, $core->statusCalls);
        $this->assertDatabaseHas('repository_grants', ['repository_id' => Uuid::fromString($id)->getBytes(), 'user_id' => $actor->id, 'role' => 'owner']);
        $this->assertSame(1, DB::table('repository_provision_requests')->where('actor_id', $actor->id)->count());
        $this->assertDatabaseMissing('git_native_stores', ['repository_id' => Uuid::fromString($id)->getBytes()]);
        $this->assertSame(['data'], array_keys($first->json()));
        $this->assertSame(['id', 'state'], array_keys($first->json('data')));
    }

    public function test_cross_user_status_and_revoked_owner_grant_are_hidden(): void
    {
        $this->enable();
        [$owner] = $this->actor();
        $id = $this->create(['displayName' => 'Private'])->assertStatus(202)->json('data.id');
        [$other] = $this->actor();
        $this->get('/workspace/repositories/'.$id.'/provisioning', ['Accept' => 'application/json'])->assertNotFound();
        $second = $this->create(['displayName' => 'Private'])->assertStatus(202)->json('data.id');
        $this->assertNotSame($id, $second);
        DB::table('repository_grants')->where('repository_id', Uuid::fromString($second)->getBytes())->delete();
        $this->get('/workspace/repositories/'.$second.'/provisioning', ['Accept' => 'application/json'])->assertNotFound();
    }

    public function test_identity_and_native_assignment_cannot_be_supplied_by_the_client(): void
    {
        $this->enable();
        [$actor,$core] = $this->actor();
        foreach (['ownerId', 'actorId', 'storageKey', 'state', 'projectId', 'filesystemUuid', 'epoch'] as $field) {
            $this->create(['displayName' => 'Demo', $field => 'forged'])->assertUnprocessable();
        }
        $this->assertSame(0, $core->contextCalls);
        $this->assertSame(0, DB::table('repositories')->where('owner_id', $actor->id)->count());
    }

    public function test_duplicate_fields_invalid_types_payload_budget_and_key_are_rejected(): void
    {
        $this->enable();
        $this->actor();
        $this->call('POST', '/workspace/repositories', [], $this->prepareCookiesForJsonRequest(), [], ['CONTENT_TYPE' => 'application/json', 'HTTP_ACCEPT' => 'application/json', 'HTTP_IDEMPOTENCY_KEY' => 'entry-request-0002'],
            '{"displayName":"first","display\u004eame":"last"}')->assertUnprocessable();
        foreach ([[], ['displayName' => null], ['displayName' => ['nested']], ['displayName' => '']] as $data) {
            $this->create($data)->assertUnprocessable();
        }
        $this->create(['displayName' => str_repeat('a', 5000)])->assertStatus(413);
        $this->create(['displayName' => 'Demo'], 'bad')->assertUnprocessable();
        $this->postJson('/workspace/repositories?owner=forged', ['displayName' => 'Demo'], ['Idempotency-Key' => 'entry-request-0003'])->assertUnprocessable();
        $this->post('/workspace/repositories', ['displayName' => 'Demo'], ['Accept' => 'application/json', 'Idempotency-Key' => 'entry-request-0004'])->assertStatus(415);
    }

    public function test_expired_receiving_session_and_current_core_denial_block_creation(): void
    {
        $this->enable();
        [$actor,$core] = $this->actor();
        $core->status = 403;
        $this->create(['displayName' => 'Demo'])->assertForbidden();
        $core->status = 503;
        $this->create(['displayName' => 'Demo'])->assertStatus(503);
        $core->status = 200;
        DB::table('identity_sessions')->where('actor_id', $actor->id)->update(['expires_at' => now()->subSecond()]);
        $this->create(['displayName' => 'Demo'])->assertUnauthorized();
        $this->assertSame(0, DB::table('repositories')->where('owner_id', $actor->id)->count());
    }

    public function test_workspace_pending_requests_are_owner_scoped_and_follow_the_creation_gate(): void
    {
        $this->enable();
        $this->actor();
        $hidden = $this->create(['displayName' => 'Other owner private request'])->assertStatus(202)->json('data.id');
        [$owner] = $this->actor();
        $visible = $this->create(['displayName' => 'My pending request'])->assertStatus(202)->json('data.id');
        $this->get('/workspace')->assertInertia(fn (AssertableInertia $page) => $page
            ->where('canCreateRepository', true)->has('pendingRepositories', 1)
            ->where('pendingRepositories.0', ['id' => $visible, 'displayName' => 'My pending request', 'state' => 'provisioning']));
        DB::table('repository_grants')->where('repository_id', Uuid::fromString($visible)->getBytes())->delete();
        $this->get('/workspace')->assertInertia(fn (AssertableInertia $page) => $page->has('pendingRepositories', 0));
        config(['repository_provisioning.enabled' => false]);
        $this->get('/workspace')->assertInertia(fn (AssertableInertia $page) => $page
            ->where('canCreateRepository', false)->has('pendingRepositories', 0));
    }
}
