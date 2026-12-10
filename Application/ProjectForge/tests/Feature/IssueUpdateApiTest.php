<?php

namespace Tests\Feature;

use App\Identity\CoreIdentity;
use App\Models\IdentityActor;
use App\Services\IssueUpdate;
use Firebase\JWT\JWT;
use GuzzleHttp\Client;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\Psr7\Response;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Ramsey\Uuid\Uuid;
use Tests\TestCase;

class IssueUpdateApiTest extends TestCase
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
            'scope' => ['issue:write'], 'generation' => 1, 'session' => str_repeat('a', 64)];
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

    private function seedIssue(array $fields = []): array
    {
        $repository = '11111111-1111-4111-8111-111111111138';
        $this->repository($repository, 'Synthetic', 'writer');
        $response = $this->postJson('/api/v1/repositories/'.$repository.'/issues', ['title' => 'Original', 'body' => 'Original body', ...$fields], [
            'Authorization' => 'Bearer '.$this->token(), 'Idempotency-Key' => 'create',
        ])->assertCreated();

        return [$repository, $response->json('data.id')];
    }

    private function change(string $repository, string $issue, array $payload, string $key = 'update', ?string $token = null)
    {
        return $this->patchJson('/api/v1/repositories/'.$repository.'/issues/'.$issue, $payload, [
            'Authorization' => 'Bearer '.($token ?? $this->token()), 'Idempotency-Key' => $key,
        ]);
    }

    public function test_move_keeps_identity_and_retry_replays_original_after_a_later_edit(): void
    {
        [$repository, $issue] = $this->seedIssue();
        $first = $this->change($repository, $issue, ['expectedVersion' => 1, 'state' => 'in_progress', 'title' => 'Moved'])->assertOk();
        $first->assertJsonPath('data.id', $issue)->assertJsonPath('data.number', 1)->assertJsonPath('data.version', 2);
        $this->change($repository, $issue, ['expectedVersion' => 2, 'body' => 'Later'], 'later')->assertOk()->assertJsonPath('data.version', 3);
        $retry = $this->change($repository, $issue, ['title' => 'Moved', 'state' => 'in_progress', 'expectedVersion' => 1])->assertOk();
        $this->assertSame($first->getContent(), $retry->getContent());
        $events = DB::table('issue_events')->where('issue_id', Uuid::fromString($issue)->getBytes())->orderBy('version')->get();
        $this->assertSame(['created', 'moved', 'updated'], $events->pluck('event_type')->all());
        $this->assertSame(3, (int) DB::table('issues')->where('id', Uuid::fromString($issue)->getBytes())->value('version'));
    }

    public function test_stale_writes_conflicting_keys_and_noop_versioning(): void
    {
        [$repository, $issue] = $this->seedIssue();
        $this->change($repository, $issue, ['expectedVersion' => 1, 'title' => 'Original'])->assertOk()->assertJsonPath('data.version', 2);
        $this->change($repository, $issue, ['expectedVersion' => 1, 'title' => 'Different'])->assertConflict()->assertJsonPath('error.code', 'idempotency_conflict');
        $this->change($repository, $issue, ['expectedVersion' => 1, 'title' => 'Different'], 'stale')->assertConflict()->assertJsonPath('error.code', 'version_conflict');
        $this->assertDatabaseCount('issue_events', 2);
    }

    public function test_date_pair_and_explicit_null_rules_preserve_omitted_fields(): void
    {
        [$repository, $issue] = $this->seedIssue(['dueDate' => '2026-12-10', 'dueTimezone' => 'Europe/Berlin']);
        $this->change($repository, $issue, ['expectedVersion' => 1, 'dueTimezone' => 'UTC'])->assertOk()
            ->assertJsonPath('data.dueDate', '2026-12-10')->assertJsonPath('data.body', 'Original body');
        $this->change($repository, $issue, ['expectedVersion' => 2, 'dueDate' => null, 'body' => ''], 'clear')->assertOk()
            ->assertJsonPath('data.dueDate', null)->assertJsonPath('data.dueTimezone', null)->assertJsonPath('data.body', '');
        foreach ([
            ['dueTimezone' => 'UTC'], ['dueDate' => '2026-12-11'], ['dueTimezone' => null],
            ['dueDate' => null, 'dueTimezone' => 'UTC'], ['title' => null], ['expectedVersion' => '3', 'body' => 'x'],
            ['ownerId' => 'forged'], [],
        ] as $changes) {
            $this->change($repository, $issue, [...['expectedVersion' => 3], ...$changes], 'invalid')->assertStatus(422);
        }
    }

    public function test_visibility_scope_roles_and_replay_revocation_are_rechecked(): void
    {
        [$repository, $issue] = $this->seedIssue();
        $other = '22222222-2222-4222-8222-222222222238';
        $this->repository($other, 'Other', 'writer');
        $payload = ['expectedVersion' => 1, 'state' => 'done'];
        $this->change($other, $issue, $payload)->assertNotFound();
        $this->change($repository, $issue, $payload, 'read-scope', $this->token(['scope' => ['issue:read']]))->assertForbidden();
        DB::table('repository_grants')->where('repository_id', Uuid::fromString($repository)->getBytes())->update(['role' => 'reader']);
        $this->change($repository, $issue, $payload)->assertForbidden();
        DB::table('repository_grants')->where('repository_id', Uuid::fromString($repository)->getBytes())->update(['role' => 'writer']);
        $this->change($repository, $issue, $payload)->assertOk();
        DB::table('repository_grants')->where('repository_id', Uuid::fromString($repository)->getBytes())->delete();
        $this->change($repository, $issue, $payload)->assertNotFound();
        $this->assertDatabaseCount('issue_events', 2);
    }

    public function test_event_failure_rolls_back_version_and_update_outcome(): void
    {
        [$repository, $issue] = $this->seedIssue();
        $this->app->instance(IssueUpdate::class, new class extends IssueUpdate
        {
            protected function recordEvent(array $event): void
            {
                throw new \RuntimeException('Synthetic persistence failure');
            }
        });
        $this->change($repository, $issue, ['expectedVersion' => 1, 'state' => 'done'])->assertStatus(500);
        $this->assertSame(1, (int) DB::table('issues')->where('id', Uuid::fromString($issue)->getBytes())->value('version'));
        $this->assertDatabaseCount('issue_events', 1);
        $this->assertDatabaseCount('idempotency_records', 1);
    }

    public function test_duplicate_patch_members_are_not_silently_overwritten(): void
    {
        [$repository, $issue] = $this->seedIssue();
        $this->call('PATCH', '/api/v1/repositories/'.$repository.'/issues/'.$issue, [], [], [], [
            'HTTP_ACCEPT' => 'application/json', 'CONTENT_TYPE' => 'application/json',
            'HTTP_AUTHORIZATION' => 'Bearer '.$this->token(), 'HTTP_IDEMPOTENCY_KEY' => 'duplicate',
        ], '{"expectedVersion":1,"body":"x","bo\u0064y":"y"}')->assertStatus(422);
        $this->assertDatabaseCount('issue_events', 1);
    }
}
