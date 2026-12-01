<?php

namespace Tests\Feature;

use App\Http\Controllers\GitBrokerController;
use App\Identity\CoreIdentity;
use App\Models\IdentityActor;
use App\Services\GitAuthority;
use App\Services\GitNativeAdmission;
use App\Services\GitStorageLedger;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Ramsey\Uuid\Uuid;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

class GitNativeAdmissionTest extends TestCase
{
    use DatabaseTransactions;

    private function fixture(): string
    {
        config(['git_broker.enabled' => true, 'git_broker.signing_key' => str_repeat('a', 64), 'identity.issuer' => 'https://core.invalid']);
        $actor = Uuid::uuid7()->getBytes();
        $repo = Uuid::uuid7();
        DB::table('identity_actors')->insert(['id' => $actor, 'issuer' => 'https://core.invalid', 'core_subject' => (string) Uuid::uuid7(), 'active' => true]);
        DB::table('repositories')->insert(['id' => $repo->getBytes(), 'owner_id' => $actor, 'display_name' => 'Native admission fixture', 'storage_key' => (string) $repo, 'state' => 'active']);
        DB::table('git_native_stores')->insert(['repository_id' => $repo->getBytes(), 'filesystem_uuid' => Uuid::uuid7()->getBytes(), 'epoch' => Uuid::uuid7()->getBytes(), 'project_id' => 900041, 'enabled' => true]);

        return (string) $repo;
    }

    private function denied(callable $action, int $status): void
    {
        try {
            $action();
            $this->fail('Invalid native admission was accepted.');
        } catch (HttpException $error) {
            $this->assertSame($status, $error->getStatusCode());
        }
    }

    private function receipt(array $ticket, string $state, int $after = 2048, bool $fenced = true): array
    {
        $raw = base64_decode($ticket['payload'], true);
        $payload = json_decode($raw, true, flags: JSON_THROW_ON_ERROR);
        $receipt = json_encode(['v' => 1, 'kind' => 'receipt', 'operationId' => $payload['operationId'],
            'ticketDigest' => hash('sha256', $raw), 'state' => $state, 'fenced' => $fenced, 'afterBytes' => $after], JSON_THROW_ON_ERROR);

        return ['payload' => base64_encode($receipt), 'signature' => hash_hmac('sha256', $receipt, str_repeat('a', 64))];
    }

    public function test_ticket_books_allocated_bytes_and_binds_the_store_before_it_is_returned(): void
    {
        $repo = $this->fixture();
        $this->freezeTime();
        $operation = (string) Uuid::uuid7();
        $native = app(GitNativeAdmission::class);
        $ticket = $native->issue($operation, $repo, 1024, 4096);
        $raw = base64_decode($ticket['payload'], true);
        $payload = json_decode($raw, true, flags: JSON_THROW_ON_ERROR);
        $this->assertSame(hash_hmac('sha256', $raw, str_repeat('a', 64)), $ticket['signature']);
        $this->assertSame($operation, $payload['operationId']);
        $this->assertSame($repo, $payload['repositoryId']);
        $this->assertSame(900041, $payload['projectId']);
        $this->assertSame(now()->addSeconds(120)->timestamp, $payload['expiresAt']);
        $this->assertSame('allocated', DB::table('git_storage_accounts')->value('measurement_kind'));
        $this->assertSame(4096, (int) DB::table('git_storage_global')->value('reserved_bytes'));
        $this->denied(fn () => $native->issue($operation, $repo, 1024, 4096), 409);
        $this->assertSame(1, DB::table('git_native_admissions')->count());
    }

    public function test_generic_completion_cannot_free_native_capacity_and_fenced_receipt_settles_once(): void
    {
        $repo = $this->fixture();
        $operation = (string) Uuid::uuid7();
        $native = app(GitNativeAdmission::class);
        $ticket = $native->issue($operation, $repo, 1024, 4096);
        $this->denied(fn () => app(GitStorageLedger::class)->settle($operation, 1, 2048, true), 403);
        $this->denied(fn () => $native->finish($this->receipt($ticket, 'closed', 2048, false)), 422);
        $bad = $this->receipt($ticket, 'closed');
        $bad['signature'] = str_repeat('0', 64);
        $this->denied(fn () => $native->finish($bad), 401);
        $this->assertSame(4096, (int) DB::table('git_storage_global')->value('reserved_bytes'));
        $result = $native->finish($this->receipt($ticket, 'closed'));
        $this->assertSame('settled', $result['state']);
        $this->assertSame($result, $native->finish($this->receipt($ticket, 'closed')));
        $this->assertSame(2048, (int) DB::table('git_storage_global')->value('used_bytes'));
        $this->assertSame(0, (int) DB::table('git_storage_global')->value('reserved_bytes'));
        DB::table('git_native_stores')->update(['epoch' => Uuid::uuid7()->getBytes()]);
        $this->denied(fn () => $native->issue((string) Uuid::uuid7(), $repo, 2048, 4096), 409);
    }

    public function test_unknown_outcome_and_expired_ticket_never_expire_the_reservation(): void
    {
        $repo = $this->fixture();
        $operation = (string) Uuid::uuid7();
        $native = app(GitNativeAdmission::class);
        $ticket = $native->issue($operation, $repo, 0, 4096);
        $native->finish($this->receipt($ticket, 'uncertain', 0, false));
        $this->travel(2)->days();
        try {
            $this->assertSame('uncertain', app(GitStorageLedger::class)->inspectRepository($repo)['pendingOperations'][0]['state']);
            $this->assertSame(4096, (int) DB::table('git_storage_global')->value('reserved_bytes'));
            $this->denied(fn () => $native->issue((string) Uuid::uuid7(), $repo, 0, 4096), 429);
        } finally {
            $this->travelBack();
        }
    }

    public function test_logical_accounts_disabled_stores_and_misaligned_allocations_are_not_adopted(): void
    {
        $repo = $this->fixture();
        $native = app(GitNativeAdmission::class);
        $this->denied(fn () => $native->issue((string) Uuid::uuid7(), $repo, 1, 4096), 422);
        DB::table('git_native_stores')->update(['enabled' => false]);
        $this->denied(fn () => $native->issue((string) Uuid::uuid7(), $repo, 0, 4096), 403);
        $this->assertSame(0, DB::table('git_storage_operations')->count());
        DB::table('git_native_stores')->update(['enabled' => true]);
        $old = (string) Uuid::uuid7();
        app(GitStorageLedger::class)->reserve($old, $repo, 0, 4096);
        app(GitStorageLedger::class)->settle($old, 1, 0, true);
        $this->denied(fn () => $native->issue((string) Uuid::uuid7(), $repo, 0, 4096), 409);
        config(['git_broker.enabled' => false]);
        $this->denied(fn () => $native->issue((string) Uuid::uuid7(), $repo, 0, 4096), 503);
    }

    public function test_receiver_requires_broker_identity_current_pat_and_server_owned_store_binding(): void
    {
        $repo = $this->fixture();
        config(['git_storage.service_secret' => str_repeat('s', 64)]);
        Route::post('/api/git/broker/admit', [GitBrokerController::class, 'admit']);
        $owner = DB::table('repositories')->where('id', Uuid::fromString($repo)->getBytes())->value('owner_id');
        $actor = IdentityActor::query()->whereKey($owner)->sole();
        DB::table('repository_grants')->insert(['repository_id' => Uuid::fromString($repo)->getBytes(), 'user_id' => $owner, 'role' => 'owner']);
        $pat = app(GitAuthority::class)->issue($actor, 1, 'write');
        $core = $this->mock(CoreIdentity::class);
        $core->shouldReceive('accountStatus')->once()->with($actor->core_subject, 1);
        $payload = ['operationId' => (string) Uuid::uuid7(), 'repositoryId' => $repo, 'beforeBytes' => 0, 'growthBytes' => 4096];
        $this->withHeaders(['Authorization' => 'Basic '.base64_encode('git:'.$pat['token'])])->postJson('/api/git/broker/admit', $payload)->assertUnauthorized();
        $this->withHeaders(['X-Git-Ledger-Service' => str_repeat('s', 64), 'Authorization' => 'Basic '.base64_encode('git:'.$pat['token'])])
            ->postJson('/api/git/broker/admit', $payload + ['projectId' => 123])->assertUnprocessable();
        $this->postJson('/api/git/broker/admit', $payload)->assertCreated()->assertHeader('Cache-Control', 'no-store, private');
        $this->assertSame(1, DB::table('git_native_admissions')->count());
        $this->assertSame(4096, (int) DB::table('git_storage_global')->value('reserved_bytes'));
    }
}
