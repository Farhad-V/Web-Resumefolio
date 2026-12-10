<?php

namespace Tests\Feature;

use App\Api\ApiProblem;
use App\Api\ReadCursor;
use App\Identity\CoreIdentity;
use App\Models\IdentityActor;
use App\Services\RepositoryReadClient;
use App\Services\RepositoryReadProjection;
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

    private function readRequest(string $repository, string $operation, array $query = [], ?string $token = null)
    {
        $query = ['revision' => str_repeat('a', 40), ...$query];

        return $this->get('/api/v1/repositories/'.$repository.'/'.$operation.'?'.http_build_query($query),
            ['Accept' => 'application/json', 'Authorization' => 'Bearer '.($token ?? $this->token())]);
    }

    public function test_files_and_history_return_authorized_results(): void
    {
        $id = (string) Uuid::uuid7();
        $revision = str_repeat('a', 40);
        $this->repository($id, 'Readable project');
        $reader = \Mockery::mock(RepositoryReadClient::class);

        foreach (['files', 'history'] as $operation) {
            $data = $operation === 'files'
                ? ['repositoryId' => $id, 'revision' => $revision, 'path' => '', 'kind' => 'directory', 'entries' => []]
                : ['repositoryId' => $id, 'revision' => $revision, 'commits' => []];

            $reader->shouldReceive('read')->once()->with(
                \Mockery::on(fn ($actor) => $actor->id === $this->actor->id),
                $id,
                ['operation' => $operation, 'revision' => $revision, 'path' => '', 'limit' => 25],
                null
            )->andReturn(['data' => $data, 'position' => null]);

            $this->app->instance(RepositoryReadClient::class, $reader);
            $response = $this->readRequest($id, $operation)
                ->assertOk()->assertExactJson(['data' => $data, 'nextCursor' => null])
                ->assertHeader('Referrer-Policy', 'no-referrer');

            $this->assertStringContainsString('no-store', $response->headers->get('Cache-Control'));
        }
    }

    public function test_read_denials_never_call_the_native_reader(): void
    {
        $id = (string) Uuid::uuid7();
        $other = (string) Uuid::uuid7();
        $this->repository($id, 'Readable project');
        $this->repository($other, 'Other actor', actor: $this->actor());
        $reader = \Mockery::mock(RepositoryReadClient::class);
        $reader->shouldNotReceive('read');
        $this->app->instance(RepositoryReadClient::class, $reader);

        foreach (['files', 'history'] as $operation) {
            $this->readRequest($id, $operation, token: '')->assertUnauthorized();
            $this->readRequest($id, $operation, token: $this->token(['scope' => ['identity:inspect']]))->assertForbidden();
            $this->readRequest($id, $operation, token: $this->token([
                'iat' => time() - 300, 'nbf' => time() - 300, 'exp' => time() - 1,
            ]))->assertUnauthorized();
            $this->readRequest($other, $operation)->assertNotFound();
            $this->readRequest((string) Uuid::uuid7(), $operation)->assertNotFound();
        }

        DB::table('repository_grants')->where('repository_id', Uuid::fromString($id)->getBytes())->delete();
        foreach (['files', 'history'] as $operation) {
            $this->readRequest($id, $operation)->assertNotFound();
        }
    }

    public function test_read_queries_reject_invalid_parameters_before_reader_access(): void
    {
        $id = (string) Uuid::uuid7();
        $this->repository($id, 'Readable project');
        $reader = \Mockery::mock(RepositoryReadClient::class);
        $reader->shouldNotReceive('read');
        $this->app->instance(RepositoryReadClient::class, $reader);

        foreach (['files', 'history'] as $operation) {
            foreach ([
                ['revision' => 'main'], ['revision' => ['invalid']],
                ['limit' => '0'], ['limit' => '101'], ['limit' => ['1']],
                ['ownerId' => 'other'],
            ] as $query) {
                $this->readRequest($id, $operation, $query)->assertStatus(422);
            }
        }

        foreach (['../secret', '/absolute', 'folder//file', 'C:/secret', 'folder\\file'] as $path) {
            $this->readRequest($id, 'files', ['path' => $path])
                ->assertStatus(422)->assertJsonPath('error.code', 'unsupported_path');
        }
        $this->readRequest($id, 'history', ['path' => 'file.txt'])->assertStatus(422);
    }

    public function test_reader_projection_rejects_cross_repository_and_extra_fields(): void
    {
        $id = (string) Uuid::uuid7();
        $revision = str_repeat('a', 40);
        $parameters = ['operation' => 'files', 'revision' => $revision, 'path' => '', 'limit' => 25];
        $value = ['data' => ['repositoryId' => $id, 'revision' => $revision,
            'path' => '', 'kind' => 'directory', 'entries' => []], 'position' => null];
        $projection = new RepositoryReadProjection;
        $this->assertSame($value, $projection->validate($value, $id, $parameters));

        $wrongRepository = $value;
        $wrongRepository['data']['repositoryId'] = (string) Uuid::uuid7();
        $extraField = $value;
        $extraField['data']['storagePath'] = '/private/repository';
        $wrongRevision = $value;
        $wrongRevision['data']['revision'] = str_repeat('b', 40);

        foreach ([$wrongRepository, $extraField, $wrongRevision] as $invalid) {
            $caught = null;
            try {
                $projection->validate($invalid, $id, $parameters);
            } catch (ApiProblem $error) {
                $caught = $error;
            }
            $this->assertInstanceOf(ApiProblem::class, $caught);
        }
    }

    public function test_read_cursor_continuation_and_context_binding(): void
    {
        $id = (string) Uuid::uuid7();
        $other = (string) Uuid::uuid7();
        $this->repository($id, 'First');
        $this->repository($other, 'Second');
        $revision = str_repeat('a', 40);
        $data = ['repositoryId' => $id, 'revision' => $revision,
            'path' => '', 'kind' => 'directory', 'entries' => []];
        $position = ['after' => 'first.txt'];
        $reader = \Mockery::mock(RepositoryReadClient::class);
        $reader->shouldReceive('read')->once()->with(
            \Mockery::type(IdentityActor::class), $id,
            ['operation' => 'files', 'revision' => $revision, 'path' => '', 'limit' => 1], null
        )->andReturn(['data' => $data, 'position' => $position]);
        $reader->shouldReceive('read')->once()->with(
            \Mockery::type(IdentityActor::class), $id,
            ['operation' => 'files', 'revision' => $revision, 'path' => '', 'limit' => 1], $position
        )->andReturn(['data' => $data, 'position' => null]);
        $this->app->instance(RepositoryReadClient::class, $reader);

        $cursor = $this->readRequest($id, 'files', ['limit' => '1'])->assertOk()->json('nextCursor');
        $this->assertIsString($cursor);
        $this->assertLessThanOrEqual(2048, strlen($cursor));

        foreach ([
            ['limit' => '2', 'cursor' => $cursor],
            ['limit' => '1', 'cursor' => $cursor.'x'],
            ['limit' => '1', 'cursor' => $cursor, 'path' => 'folder'],
            ['limit' => '1', 'cursor' => $cursor, 'revision' => str_repeat('b', 40)],
        ] as $query) {
            $this->readRequest($id, 'files', $query)->assertStatus(422)->assertJsonPath('error.code', 'invalid_cursor');
        }
        $this->readRequest($other, 'files', ['limit' => '1', 'cursor' => $cursor])
            ->assertStatus(422)->assertJsonPath('error.code', 'invalid_cursor');
        $this->readRequest($id, 'history', ['limit' => '1', 'cursor' => $cursor])
            ->assertStatus(422)->assertJsonPath('error.code', 'invalid_cursor');
        $this->readRequest($id, 'files', ['limit' => '1', 'cursor' => $cursor])
            ->assertOk()->assertJsonPath('nextCursor', null);
    }

    public function test_expired_cursor_is_unavailable_without_reader_access(): void
    {
        $id = (string) Uuid::uuid7();
        $this->repository($id, 'Project');
        $cursors = new ReadCursor;
        $parameters = ['operation' => 'files', 'revision' => str_repeat('a', 40), 'path' => '', 'limit' => 25];
        $cursor = $cursors->store($this->actor, $cursors->context($this->actor, $id, $parameters), ['after' => 'first.txt']);
        DB::table('git_read_cursors')->where('actor_id', $this->actor->id)->update(['expires_at' => now()->subSecond()]);

        $reader = \Mockery::mock(RepositoryReadClient::class);
        $reader->shouldNotReceive('read');
        $this->app->instance(RepositoryReadClient::class, $reader);
        $this->readRequest($id, 'files', ['cursor' => $cursor])
            ->assertStatus(409)->assertJsonPath('error.code', 'cursor_unavailable');
    }

    public function test_cursor_does_not_preserve_revoked_repository_access(): void
    {
        $id = (string) Uuid::uuid7();
        $this->repository($id, 'Project');
        $cursors = new ReadCursor;
        $parameters = ['operation' => 'files', 'revision' => str_repeat('a', 40), 'path' => '', 'limit' => 25];
        $cursor = $cursors->store($this->actor, $cursors->context($this->actor, $id, $parameters), ['after' => 'first.txt']);
        DB::table('repository_grants')->where('repository_id', Uuid::fromString($id)->getBytes())->delete();

        $reader = \Mockery::mock(RepositoryReadClient::class);
        $reader->shouldNotReceive('read');
        $this->app->instance(RepositoryReadClient::class, $reader);
        $this->readRequest($id, 'files', ['cursor' => $cursor])
            ->assertNotFound()->assertJsonPath('error.code', 'resource_not_found');
    }
}
