<?php

namespace Tests\Feature;

use App\Identity\CoreIdentity;
use App\Models\IdentityActor;
use App\Services\RepositoryProvisioning;
use App\Services\RepositoryProvisionReceipts;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Ramsey\Uuid\Uuid;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

class RepositoryProvisionReceiptsTest extends TestCase
{
    use DatabaseTransactions;

    private function fixture(): array
    {
        config(['identity.issuer' => 'https://core.invalid', 'repository_provisioning.enabled' => true,
            'repository_provisioning.signing_key' => str_repeat('a', 64)]);
        $actor = new IdentityActor;
        $actor->id = Uuid::uuid7()->getBytes();
        $actor->issuer = config('identity.issuer');
        $actor->core_subject = (string) Uuid::uuid7();
        $actor->active = true;
        $actor->save();
        $core = $this->mock(CoreIdentity::class);
        $core->shouldReceive('accountStatus')->andReturnNull();
        $repo = app(RepositoryProvisioning::class)->request($actor, 1, 'provision-request-0001', 'Demo', $core)['id'];
        $service = app(RepositoryProvisionReceipts::class);
        $envelope = $service->begin($actor, 1, $repo, (string) Uuid::uuid7(), (string) Uuid::uuid7(), 900100, $core);
        $ticket = json_decode(base64_decode($envelope['payload']), true);

        return [$actor, $core, $repo, $service, $envelope, $ticket];
    }

    private function receipt(array $ticket, string $state = 'initialized', array $changes = []): array
    {
        $data = array_intersect_key($ticket, array_flip(['operationId', 'repositoryId', 'filesystemUuid', 'epoch', 'projectId']));
        $data += ['v' => 1, 'kind' => 'provision-receipt', 'ticketDigest' => hash('sha256', json_encode($ticket, JSON_UNESCAPED_SLASHES)),
            'state' => $state, 'fenced' => $state === 'initialized'];
        if ($state === 'initialized') {
            $data += ['allocatedBytes' => 32768, 'inodeLimit' => 4096];
        }
        $raw = json_encode(array_replace($data, $changes), JSON_UNESCAPED_SLASHES);

        return ['payload' => base64_encode($raw), 'signature' => hash_hmac('sha256', $raw, config('repository_provisioning.signing_key'))];
    }

    private function denied(callable $action, int $status): void
    {
        try {
            $action();
            $this->fail('Invalid provisioning must be denied.');
        } catch (HttpException $error) {
            $this->assertSame($status, $error->getStatusCode());
        }
    }

    public function test_receipt_settles_capacity_once_and_activation_is_separate(): void
    {
        [$actor,$core,$repo,$service,$envelope,$ticket] = $this->fixture();
        $id = Uuid::fromString($repo)->getBytes();
        $this->assertSame(1048576, (int) DB::table('git_storage_global')->where('id', 1)->sole()->reserved_bytes);
        $this->assertSame($envelope, $service->begin($actor, 1, $repo, $ticket['filesystemUuid'], $ticket['epoch'], 900100, $core));
        $receipt = $this->receipt($ticket);
        $service->finish($receipt);
        $service->finish($receipt);
        $global = DB::table('git_storage_global')->where('id', 1)->sole();
        $this->assertSame(32768, (int) $global->used_bytes);
        $this->assertSame(0, (int) $global->reserved_bytes);
        $this->assertDatabaseHas('repositories', ['id' => $id, 'state' => 'provisioning']);
        $this->assertDatabaseHas('git_native_stores', ['repository_id' => $id, 'enabled' => false]);
        $service->activate($actor, 1, $repo, $core);
        $this->assertDatabaseHas('repositories', ['id' => $id, 'state' => 'active']);
        $this->assertDatabaseHas('git_native_stores', ['repository_id' => $id, 'enabled' => true]);
    }

    public function test_uncertain_receipt_retains_reservation_and_cannot_activate(): void
    {
        [$actor,$core,$repo,$service,,$ticket] = $this->fixture();
        $service->finish($this->receipt($ticket, 'uncertain'));
        $this->assertSame(1048576, (int) DB::table('git_storage_global')->where('id', 1)->sole()->reserved_bytes);
        $this->denied(fn () => $service->activate($actor, 1, $repo, $core), 409);
        $this->assertDatabaseHas('repositories', ['id' => Uuid::fromString($repo)->getBytes(), 'state' => 'provisioning']);
    }

    public function test_signature_purpose_and_storage_binding_cannot_be_substituted(): void
    {
        [,,,$service,,$ticket] = $this->fixture();
        $receipt = $this->receipt($ticket);
        $receipt['signature'] = str_repeat('0', 64);
        $this->denied(fn () => $service->finish($receipt), 401);
        $this->denied(fn () => $service->finish($this->receipt($ticket, 'initialized', ['kind' => 'receipt'])), 422);
        $this->denied(fn () => $service->finish($this->receipt($ticket, 'initialized', ['projectId' => 900101])), 403);
        $this->denied(fn () => $service->finish($this->receipt($ticket, 'initialized', ['allocatedBytes' => 1049600])), 422);
        $this->assertSame(1048576, (int) DB::table('git_storage_global')->where('id', 1)->sole()->reserved_bytes);
    }

    public function test_accounting_can_settle_after_owner_revocation_but_activation_is_denied(): void
    {
        [$actor,$core,$repo,$service,,$ticket] = $this->fixture();
        $actor->active = false;
        $actor->save();
        $service->finish($this->receipt($ticket));
        $this->denied(fn () => $service->activate($actor, 1, $repo, $core), 403);
        $this->assertSame(32768, (int) DB::table('git_storage_global')->where('id', 1)->sole()->used_bytes);
        $this->assertDatabaseHas('git_native_stores', ['repository_id' => Uuid::fromString($repo)->getBytes(), 'enabled' => false]);
    }

    public function test_changed_store_assignment_and_removed_owner_grant_are_denied(): void
    {
        [$actor,$core,$repo,$service,,$ticket] = $this->fixture();
        $this->denied(fn () => $service->begin($actor, 1, $repo, $ticket['filesystemUuid'], $ticket['epoch'], 900101, $core), 409);
        $service->finish($this->receipt($ticket));
        DB::table('repository_grants')->where('repository_id', Uuid::fromString($repo)->getBytes())->delete();
        $this->denied(fn () => $service->activate($actor, 1, $repo, $core), 403);
    }

    public function test_disabled_provisioning_rejects_receipts_and_activation(): void
    {
        [$actor,$core,$repo,$service,,$ticket] = $this->fixture();
        config(['repository_provisioning.enabled' => false]);
        $this->denied(fn () => $service->finish($this->receipt($ticket)), 503);
        $this->denied(fn () => $service->activate($actor, 1, $repo, $core), 503);
    }

    public function test_storage_epoch_change_after_receipt_blocks_activation(): void
    {
        [$actor,$core,$repo,$service,,$ticket] = $this->fixture();
        $service->finish($this->receipt($ticket));
        DB::table('git_native_stores')->where('repository_id', Uuid::fromString($repo)->getBytes())
            ->update(['epoch' => Uuid::uuid7()->getBytes()]);
        $this->denied(fn () => $service->activate($actor, 1, $repo, $core), 409);
    }

    public function test_current_core_outage_blocks_activation_after_settlement(): void
    {
        [$actor,,$repo,$service,,$ticket] = $this->fixture();
        $service->finish($this->receipt($ticket));
        $unavailable = \Mockery::mock(CoreIdentity::class);
        $unavailable->shouldReceive('accountStatus')->once()->andThrow(new HttpException(503));
        $this->denied(fn () => $service->activate($actor, 1, $repo, $unavailable), 503);
        $this->assertDatabaseHas('git_native_stores', ['repository_id' => Uuid::fromString($repo)->getBytes(), 'enabled' => false]);
    }
}
