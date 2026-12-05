<?php

namespace Tests\Feature;

use App\Identity\CoreIdentity;
use App\Models\IdentityActor;
use GuzzleHttp\Client;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\Psr7\Response;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Inertia\Testing\AssertableInertia as Assert;
use Ramsey\Uuid\Uuid;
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
        $this->get('/workspace')->assertUnauthorized()->assertJsonPath('error.code', 'invalid_identity');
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
        $this->get('/workspace')->assertForbidden()->assertJsonPath('error.code', 'forbidden');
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
        $this->get('/workspace')->assertStatus(503)->assertJsonPath('error.code', 'authority_unavailable');
        $this->assertDatabaseMissing('identity_sessions', ['actor_id' => $actor->id]);
    }
}
