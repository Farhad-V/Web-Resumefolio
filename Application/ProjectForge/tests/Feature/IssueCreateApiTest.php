<?php

namespace Tests\Feature;

use App\Identity\CoreIdentity;
use App\Models\IdentityActor;
use App\Services\IssueCreate;
use Firebase\JWT\JWT;
use GuzzleHttp\Client;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\Psr7\Response;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Ramsey\Uuid\Uuid;
use Tests\TestCase;

class IssueCreateApiTest extends TestCase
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

    private function createIssue(string $repository, array $payload, string $key = 'synthetic-key', ?string $token = null)
    {
        return $this->postJson('/api/v1/repositories/'.$repository.'/issues', $payload, [
            'Authorization' => 'Bearer '.($token ?? $this->token()), 'Idempotency-Key' => $key,
        ]);
    }

    public function test_create_and_matching_retry_have_exactly_one_issue_event_and_number(): void
    {
        $id = '11111111-1111-4111-8111-111111111138';
        $this->repository($id, 'Synthetic', 'writer');
        $first = $this->createIssue($id, ['title' => '  Example  ', 'body' => ''])->assertCreated();
        $retry = $this->createIssue($id, ['body' => '', 'title' => 'Example'])->assertCreated();
        $this->assertSame($first->getContent(), $retry->getContent());
        $first->assertJsonPath('data.title', 'Example')->assertJsonPath('data.number', 1)->assertJsonPath('data.version', 1);
        $this->assertDatabaseCount('issues', 1);
        $this->assertDatabaseCount('issue_events', 1);
        $this->assertDatabaseCount('idempotency_records', 1);
        $this->assertSame(2, (int) DB::table('repositories')->where('id', Uuid::fromString($id)->getBytes())->value('next_issue_no'));
        $this->createIssue($id, ['title' => 'Changed', 'body' => ''])->assertConflict()->assertJsonPath('error.code', 'idempotency_conflict');
    }

    public function test_read_scope_reader_role_and_revoked_grant_cannot_write_or_replay(): void
    {
        $id = '11111111-1111-4111-8111-111111111138';
        $this->repository($id, 'Synthetic', 'reader');
        $this->createIssue($id, ['title' => 'x', 'body' => ''])->assertForbidden();
        DB::table('repository_grants')->where('repository_id', Uuid::fromString($id)->getBytes())->update(['role' => 'writer']);
        $this->createIssue($id, ['title' => 'x', 'body' => ''], 'key', $this->token(['scope' => ['issue:read']]))->assertForbidden();
        $this->createIssue($id, ['title' => 'x', 'body' => ''])->assertCreated();
        DB::table('repository_grants')->where('repository_id', Uuid::fromString($id)->getBytes())->delete();
        $this->createIssue($id, ['title' => 'x', 'body' => ''])->assertNotFound();
        $this->assertDatabaseCount('issue_events', 1);
    }

    public function test_fields_dates_types_and_assignee_eligibility_are_validated(): void
    {
        $id = '11111111-1111-4111-8111-111111111138';
        $this->repository($id, 'Synthetic', 'writer');
        foreach ([
            ['title' => ' ', 'body' => ''], ['title' => 'x', 'body' => null],
            ['title' => 'x', 'body' => '', 'ownerId' => 'forged'],
            ['title' => 'x', 'body' => '', 'priority' => null],
            ['title' => 'x', 'body' => '', 'dueDate' => '2026-02-30', 'dueTimezone' => 'Europe/Berlin'],
            ['title' => 'x', 'body' => '', 'dueDate' => '2026-12-10'],
            ['title' => 'x', 'body' => '', 'assigneeId' => (string) Uuid::uuid7()],
        ] as $payload) {
            $this->createIssue($id, $payload)->assertStatus(422);
        }
        $this->createIssue($id, ['title' => 'x', 'body' => '', 'assigneeId' => (string) Uuid::fromBytes($this->actor->id),
            'dueDate' => '2026-12-10', 'dueTimezone' => 'Europe/Berlin'])->assertCreated()->assertJsonPath('data.dueDate', '2026-12-10');
    }

    public function test_duplicate_json_members_and_malformed_json_are_rejected(): void
    {
        $id = '11111111-1111-4111-8111-111111111138';
        $this->repository($id, 'Synthetic', 'writer');
        foreach ([
            ['{"title":"x","ti\u0074le":"y","body":""}', 422],
            ['{"title":', 400],
        ] as [$raw, $status]) {
            $this->call('POST', '/api/v1/repositories/'.$id.'/issues', [], [], [], [
                'HTTP_ACCEPT' => 'application/json', 'CONTENT_TYPE' => 'application/json',
                'HTTP_AUTHORIZATION' => 'Bearer '.$this->token(), 'HTTP_IDEMPOTENCY_KEY' => 'key',
            ], $raw)->assertStatus($status);
        }
        $this->assertDatabaseCount('issues', 0);
    }

    public function test_pending_record_is_retained_and_expiry_is_from_completion(): void
    {
        $id = '11111111-1111-4111-8111-111111111138';
        $this->repository($id, 'Synthetic', 'writer');
        $payload = ['title' => 'x', 'body' => ''];
        $this->createIssue($id, $payload)->assertCreated();
        $row = DB::table('idempotency_records')->sole();
        $this->assertSame(7 * 86400, strtotime($row->expires_at) - strtotime($row->completed_at));
        DB::table('idempotency_records')->where('id', $row->id)->update([
            'state' => 'uncertain', 'expires_at' => now()->subDay(),
            'response_status' => null, 'response_json' => null, 'completed_at' => null,
        ]);
        $this->createIssue($id, $payload)->assertConflict()->assertJsonPath('error.code', 'operation_pending');
        $this->assertDatabaseCount('issues', 1);
        $this->assertDatabaseCount('idempotency_records', 1);
    }

    public function test_event_failure_rolls_back_issue_number_and_outcome_together(): void
    {
        $id = '11111111-1111-4111-8111-111111111138';
        $this->repository($id, 'Synthetic', 'writer');
        $this->app->instance(IssueCreate::class, new class extends IssueCreate
        {
            protected function recordEvent(array $event): void
            {
                throw new \RuntimeException('Synthetic persistence failure');
            }
        });
        $this->createIssue($id, ['title' => 'x', 'body' => ''])->assertStatus(500);
        $this->assertDatabaseCount('issues', 0);
        $this->assertDatabaseCount('issue_events', 0);
        $this->assertDatabaseCount('idempotency_records', 0);
        $this->assertSame(1, (int) DB::table('repositories')->where('id', Uuid::fromString($id)->getBytes())->value('next_issue_no'));
    }
}
