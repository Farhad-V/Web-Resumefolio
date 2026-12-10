<?php

namespace Tests\Feature;

use App\Identity\CoreIdentity;
use App\Models\IdentityActor;
use Firebase\JWT\JWT;
use GuzzleHttp\Client;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\Psr7\Response;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Ramsey\Uuid\Uuid;
use Tests\TestCase;

class IssueApiTest extends TestCase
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
            'scope' => ['issue:read'], 'generation' => 1, 'session' => str_repeat('a', 64)];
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

    private function issue(string $repository, int $number, string $state = 'todo', string $body = ''): void
    {
        DB::table('issues')->insert([
            'id' => Uuid::uuid7()->getBytes(),
            'repository_id' => Uuid::fromString($repository)->getBytes(),
            'issue_no' => $number, 'title' => 'Synthetic issue '.$number,
            'body' => $body, 'state' => $state, 'priority' => 'normal',
            'version' => 1, 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    private function issues(string $repository, array $query = [], ?string $token = null)
    {
        return $this->get('/api/v1/repositories/'.$repository.'/issues?'.http_build_query($query),
            ['Accept' => 'application/json', 'Authorization' => 'Bearer '.($token ?? $this->token())]);
    }

    public function test_issue_pages_are_filtered_ordered_and_have_only_selected_fields(): void
    {
        $id = '11111111-1111-4111-8111-111111111138';
        $this->repository($id, 'Synthetic');
        $this->issue($id, 1);
        $this->issue($id, 2, 'done');
        $this->issue($id, 3);
        $first = $this->issues($id, ['state' => 'todo', 'limit' => '1'])->assertOk();
        $first->assertJsonPath('data.0.number', 1)->assertJsonCount(1, 'data');
        $this->assertSame(
            ['id', 'repositoryId', 'number', 'title', 'body', 'state', 'priority', 'assigneeId', 'dueDate', 'dueTimezone', 'version'],
            array_keys($first->json('data.0'))
        );
        $this->issues($id, ['state' => 'todo', 'limit' => '1', 'cursor' => $first->json('nextCursor')])
            ->assertOk()->assertJsonPath('data.0.number', 3)->assertJsonPath('nextCursor', null);
    }

    public function test_scope_visibility_and_query_validation_are_enforced(): void
    {
        $id = '11111111-1111-4111-8111-111111111138';
        $hidden = '22222222-2222-4222-8222-222222222238';
        $this->repository($id, 'Visible');
        $this->repository($hidden, 'Hidden', null);
        $this->issues($id, [], $this->token(['scope' => ['repository:read']]))->assertForbidden();
        $this->issues($hidden, ['unexpected' => 'x'])->assertNotFound();
        foreach ([
            ['limit' => '0'], ['limit' => '101'], ['limit' => ['1']],
            ['state' => 'invalid'], ['state' => ''], ['ownerId' => 'forged'],
        ] as $query) {
            $this->issues($id, $query)->assertStatus(422);
        }
    }

    public function test_issue_cursor_binds_filter_limit_repository_and_current_grants(): void
    {
        $id = '11111111-1111-4111-8111-111111111138';
        $other = '22222222-2222-4222-8222-222222222238';
        $this->repository($id, 'First');
        $this->repository($other, 'Second');
        $this->issue($id, 1);
        $this->issue($id, 2);
        $cursor = $this->issues($id, ['limit' => '1'])->assertOk()->json('nextCursor');
        $this->assertIsString($cursor);
        foreach ([
            ['limit' => '2', 'cursor' => $cursor],
            ['limit' => '1', 'state' => 'todo', 'cursor' => $cursor],
            ['limit' => '1', 'cursor' => $cursor.'x'],
        ] as $query) {
            $this->issues($id, $query)->assertStatus(422)->assertJsonPath('error.code', 'invalid_cursor');
        }
        $this->issues($other, ['limit' => '1', 'cursor' => $cursor])->assertStatus(422);
        DB::table('repository_grants')->where('repository_id', Uuid::fromString($id)->getBytes())->delete();
        $this->issues($id, ['limit' => '1', 'cursor' => $cursor])->assertNotFound();
    }

    public function test_full_serialized_budget_shortens_pages_without_skipping_issues(): void
    {
        $id = '11111111-1111-4111-8111-111111111138';
        $this->repository($id, 'Large synthetic page');
        foreach (range(1, 25) as $number) {
            $this->issue($id, $number, 'todo', str_repeat("\x01", 65535));
        }
        $first = $this->issues($id, ['limit' => '100'])->assertOk();
        $this->assertLessThanOrEqual(8388608, strlen($first->getContent()));
        $this->assertNotNull($first->json('nextCursor'));
        $second = $this->issues($id, ['limit' => '100', 'cursor' => $first->json('nextCursor')])->assertOk();
        $this->assertSame(range(1, 25), array_column([
            ...$first->json('data'), ...$second->json('data'),
        ], 'number'));
        $second->assertJsonPath('nextCursor', null);
    }

    public function test_unavailable_core_never_becomes_an_empty_issue_page(): void
    {
        $id = '11111111-1111-4111-8111-111111111138';
        $this->repository($id, 'Synthetic');
        $this->authority([new Response(503)]);
        $this->issues($id)->assertStatus(503)->assertJsonPath('error.code', 'authority_unavailable');
    }
}
