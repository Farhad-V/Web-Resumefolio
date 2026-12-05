<?php

namespace Tests\Feature;

use App\Identity\CoreIdentity;
use App\Models\IdentityActor;
use Firebase\JWT\JWT;
use GuzzleHttp\Client;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\Psr7\Response;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Route;
use Ramsey\Uuid\Uuid;
use Tests\TestCase;

class RepositoryApiTest extends TestCase
{
    use DatabaseTransactions;

    private string $private = '';

    private array $claims;

    private IdentityActor $actor;

    protected function setUp(): void
    {
        parent::setUp();
        $key = openssl_pkey_new(['private_key_bits' => 2048, 'private_key_type' => OPENSSL_KEYTYPE_RSA]);
        openssl_pkey_export($key, $this->private);
        config(['identity.enabled' => true, 'identity.issuer' => 'https://core.invalid', 'identity.redirect' => 'https://forge.invalid/identity/callback',
            'identity.client_id' => '11111111-1111-4111-8111-111111111138', 'identity.public_key' => openssl_pkey_get_details($key)['key'], 'identity.status_secret' => str_repeat('s', 64)]);
        Route::prefix('api')->middleware('api')->group(base_path('routes/api.php'));
        $this->actor = $this->actor();
        $now = time();
        $this->claims = ['iss' => config('identity.issuer'), 'aud' => 'projectforge-api', 'sub' => $this->actor->core_subject,
            'iat' => $now, 'nbf' => $now, 'exp' => $now + 300, 'jti' => (string) Uuid::uuid7(),
            'scope' => ['repository:read'], 'generation' => 1, 'session' => str_repeat('a', 64)];
        $this->authority();
    }

    private function actor(): IdentityActor
    {
        $actor = new IdentityActor;
        $actor->id = Uuid::uuid7()->getBytes();
        $actor->issuer = config('identity.issuer');
        $actor->core_subject = (string) Uuid::uuid7();
        $actor->active = true;
        $actor->save();

        return $actor;
    }

    private function authority(?array $responses = null): void
    {
        $responses ??= array_fill(0, 40, new Response(200, ['Content-Type' => 'application/json'], json_encode(['userId' => $this->actor->core_subject, 'active' => true, 'entitled' => true])));
        $handler = new MockHandler($responses);
        $this->app->instance(CoreIdentity::class, new class($handler) extends CoreIdentity
        {
            public function __construct(private MockHandler $handler) {}

            public function client(): Client
            {
                return new Client(['handler' => $this->handler]);
            }
        });
    }

    private function token(array $overrides = []): string
    {
        return JWT::encode([...$this->claims, ...$overrides], $this->private, 'RS256');
    }

    private function listing(string $query = '', ?string $token = null)
    {
        return $this->get('/api/v1/repositories'.$query, ['Accept' => 'application/json', 'Authorization' => 'Bearer '.($token ?? $this->token())]);
    }

    private function repository(string $id, string $name, ?string $role = 'reader', string $state = 'active', ?IdentityActor $actor = null): void
    {
        $actor ??= $this->actor;
        $bytes = Uuid::fromString($id)->getBytes();
        DB::table('repositories')->insert(['id' => $bytes, 'owner_id' => $actor->id, 'display_name' => $name, 'storage_key' => 'private-storage-'.$id,
            'state' => $state, 'created_at' => now(), 'updated_at' => now()]);
        if ($role !== null) {
            DB::table('repository_grants')->insert(['repository_id' => $bytes, 'user_id' => $actor->id, 'role' => $role]);
        }
    }

    public function test_permitted_uuid_ordered_pages_recheck_grants_and_hide_private_fields(): void
    {
        $first = '10000000-0000-4000-8000-000000000001';
        $second = '20000000-0000-4000-8000-000000000001';
        $last = '30000000-0000-4000-8000-000000000001';
        $this->repository($last, 'Third');
        $this->repository($first, 'First');
        $this->repository($second, 'Second', 'writer');
        $this->repository('01000000-0000-4000-8000-000000000001', 'Hidden', null);
        $this->repository('02000000-0000-4000-8000-000000000001', 'Archived', 'owner', 'archived');
        $this->repository('03000000-0000-4000-8000-000000000001', 'Other actor', 'owner', actor: $this->actor());
        $this->repository('04000000-0000-4000-8000-000000000001', 'Invalid grant', 'invalid');
        $page = $this->listing('?limit=1')->assertOk()->assertJsonPath('data', [['id' => $first, 'displayName' => 'First']])->assertHeader('Referrer-Policy', 'no-referrer');
        $cursor = $page->json('nextCursor');
        $this->assertIsString($cursor);
        $this->assertLessThanOrEqual(2048, strlen($cursor));
        $this->assertStringContainsString('no-store', $page->headers->get('Cache-Control'));
        $this->assertStringNotContainsString('private-storage', $page->getContent());
        DB::table('repository_grants')->where('repository_id', Uuid::fromString($second)->getBytes())->delete();
        $this->listing('?'.http_build_query(['limit' => 1, 'cursor' => $cursor]))->assertOk()->assertExactJson(['data' => [['id' => $last, 'displayName' => 'Third']], 'nextCursor' => null]);
    }

    public function test_cursor_is_bound_to_actor_operation_and_page_context(): void
    {
        foreach ([1, 2] as $i) {
            $this->repository('10000000-0000-4000-8000-00000000000'.$i, 'Project '.$i);
        }
        $cursor = $this->listing('?limit=1')->assertOk()->json('nextCursor');
        $payload = json_decode(Crypt::decryptString($cursor), true, flags: JSON_THROW_ON_ERROR);
        $payload['operation'] = 'repository-history';
        foreach ([['limit' => 2, 'cursor' => $cursor], ['limit' => 1, 'cursor' => $cursor.'x'],
            ['limit' => 1, 'cursor' => Crypt::encryptString(json_encode($payload, JSON_THROW_ON_ERROR))]] as $query) {
            $this->listing('?'.http_build_query($query))->assertStatus(422)->assertJsonPath('error.code', 'invalid_cursor');
        }
        $other = $this->actor();
        $this->authority([new Response(200, [], json_encode(['userId' => $other->core_subject, 'active' => true, 'entitled' => true]))]);
        $this->listing('?'.http_build_query(['limit' => 1, 'cursor' => $cursor]), $this->token(['sub' => $other->core_subject]))->assertStatus(422)->assertJsonPath('error.code', 'invalid_cursor');
    }

    public function test_scope_audience_expiry_and_service_credentials_are_not_interchangeable(): void
    {
        $this->listing('', '')->assertUnauthorized()->assertJsonPath('error.code', 'invalid_identity');
        $this->listing('', config('identity.status_secret'))->assertUnauthorized();
        $this->listing('', $this->token(['scope' => ['identity:inspect']]))->assertForbidden();
        $this->listing('', $this->token(['scope' => ['repository:read', 'identity:inspect']]))->assertForbidden();
        $this->listing('', $this->token(['aud' => 'other-api']))->assertUnauthorized();
        $this->listing('', $this->token(['iat' => time() - 300, 'nbf' => time() - 300, 'exp' => time() - 1]))->assertUnauthorized();
        $this->get('/api/identity', ['Accept' => 'application/json', 'Authorization' => 'Bearer '.$this->token()])->assertForbidden();
    }

    public function test_current_core_denial_and_outage_do_not_become_empty_success(): void
    {
        $body = fn (bool $active) => new Response(200, [], json_encode(['userId' => $this->actor->core_subject, 'active' => $active, 'entitled' => true]));
        $this->authority([$body(true), $body(false), new Response(503)]);
        $this->listing()->assertOk()->assertExactJson(['data' => [], 'nextCursor' => null]);
        $this->listing()->assertForbidden()->assertJsonMissingPath('data');
        $this->listing()->assertStatus(503)->assertJsonPath('error.code', 'authority_unavailable')->assertJsonMissingPath('data');
        $this->actor->update(['active' => false]);
        $this->listing()->assertNotFound()->assertJsonPath('error.code', 'resource_not_found');
    }

    public function test_forbidden_fields_invalid_limits_cursors_and_get_bodies_are_rejected(): void
    {
        foreach (['?ownerId=other', '?limit=0', '?limit=101', '?limit=1.5', '?limit[]=1'] as $query) {
            $this->listing($query)->assertStatus(422)->assertJsonPath('error.code', 'validation_failed');
        }
        foreach (['?cursor=', '?cursor[]=invalid', '?cursor='.str_repeat('x', 2049)] as $query) {
            $this->listing($query)->assertStatus(422)->assertJsonPath('error.code', 'invalid_cursor');
        }
        $this->getJson('/api/v1/repositories', ['Authorization' => 'Bearer '.$this->token()])->assertStatus(422)->assertJsonPath('error.code', 'validation_failed');
    }

    public function test_database_failure_returns_a_sanitized_dependency_error(): void
    {
        Log::spy();
        DB::listen(function ($query) {
            if (str_contains($query->sql, '`repositories`')) {
                throw new QueryException('mysql', 'private-query-secret', [], new \RuntimeException('private-dependency-details'));
            }
        });
        $response = $this->listing()->assertStatus(503)->assertJsonPath('error.code', 'dependency_unavailable')->assertJsonMissingPath('data');
        $this->assertStringNotContainsString('private-', $response->getContent());
        $this->assertTrue(Uuid::isValid($response->json('correlationId')));
        $this->assertSame([], (array) $response->json('error.fields'));
        Log::shouldNotHaveReceived('error');
        Log::shouldHaveReceived('log')->once()->with('error', 'Scoped API request denied', \Mockery::on(fn ($context) => array_keys($context) === ['correlationId', 'status', 'exceptionType']));
    }
}
