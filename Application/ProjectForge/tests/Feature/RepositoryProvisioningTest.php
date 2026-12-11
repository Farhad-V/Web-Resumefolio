<?php

namespace Tests\Feature;

use App\Identity\CoreIdentity;
use App\Models\IdentityActor;
use App\Repositories\VisibleRepositories;
use App\Services\GitAuthority;
use App\Services\RepositoryProvisioning;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Ramsey\Uuid\Uuid;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

class RepositoryProvisioningTest extends TestCase
{
    use DatabaseTransactions;

    private function actor(): IdentityActor
    {
        config(['identity.issuer' => 'https://core.invalid']);
        $actor = new IdentityActor;
        $actor->id = Uuid::uuid7()->getBytes();
        $actor->issuer = config('identity.issuer');
        $actor->core_subject = (string) Uuid::uuid7();
        $actor->active = true;
        $actor->save();

        return $actor;
    }

    private function denied(callable $action, int $status): void
    {
        try {
            $action();
            $this->fail('Provisioning should be denied.');
        } catch (HttpException $error) {
            $this->assertSame($status, $error->getStatusCode());
        }
    }

    public function test_request_replays_without_creating_an_active_or_native_repository(): void
    {
        $actor = $this->actor();
        $core = $this->mock(CoreIdentity::class);
        $core->shouldReceive('accountStatus')->with($actor->core_subject, 7)->twice();
        $service = app(RepositoryProvisioning::class);
        $first = $service->request($actor, 7, 'request-key-00001', ' Demo ', $core);
        $second = $service->request($actor, 7, 'request-key-00001', 'Demo', $core);
        $this->assertTrue($first['created']);
        $this->assertFalse($second['created']);
        $this->assertSame($first['id'], $second['id']);
        $this->assertSame('provisioning', $first['state']);
        $bytes = Uuid::fromString($first['id'])->getBytes();
        $this->assertDatabaseHas('repositories', ['id' => $bytes, 'owner_id' => $actor->id,
            'display_name' => 'Demo', 'storage_key' => $first['id'], 'state' => 'provisioning']);
        $this->assertDatabaseHas('repository_grants', ['repository_id' => $bytes, 'user_id' => $actor->id, 'role' => 'owner']);
        $this->assertSame(1, DB::table('repository_provision_requests')->where('actor_id', $actor->id)->count());
        $this->assertDatabaseMissing('git_native_stores', ['repository_id' => $bytes]);
        $this->assertDatabaseMissing('git_storage_accounts', ['repository_id' => $bytes]);
        $this->assertSame(0, app(VisibleRepositories::class)->query($actor)->count());
        $pat = app(GitAuthority::class)->issue($actor, 7, 'write');
        $this->denied(fn () => app(GitAuthority::class)->authorize($pat['token'], $first['id'], 'write', $core), 403);
    }

    public function test_changed_payload_conflicts_and_request_keys_are_owner_scoped(): void
    {
        $actor = $this->actor();
        $other = $this->actor();
        $core = $this->mock(CoreIdentity::class);
        $core->shouldReceive('accountStatus')->times(3);
        $service = app(RepositoryProvisioning::class);
        $first = $service->request($actor, 1, 'request-key-00002', 'First', $core);
        $this->denied(fn () => $service->request($actor, 1, 'request-key-00002', 'Changed', $core), 409);
        $second = $service->request($other, 1, 'request-key-00002', 'First', $core);
        $this->assertNotSame($first['id'], $second['id']);
        $this->assertSame(0, DB::table('repository_grants')->where('repository_id', Uuid::fromString($first['id'])->getBytes())->where('user_id', $other->id)->count());
    }

    public function test_revoked_authority_blocks_replay_and_new_requests(): void
    {
        $actor = $this->actor();
        $core = $this->mock(CoreIdentity::class);
        $calls = 0;
        $core->shouldReceive('accountStatus')->times(3)->andReturnUsing(function () use (&$calls): void {
            if (++$calls > 1) {
                throw new HttpException(403);
            }
        });
        $service = app(RepositoryProvisioning::class);
        $service->request($actor, 1, 'request-key-00003', 'Demo', $core);
        $this->denied(fn () => $service->request($actor, 1, 'request-key-00003', 'Demo', $core), 403);
        $this->denied(fn () => $service->request($actor, 1, 'request-key-00004', 'Demo', $core), 403);
        $this->assertSame(1, DB::table('repository_provision_requests')->where('actor_id', $actor->id)->count());
    }

    public function test_unavailable_core_creates_no_partial_repository_or_grant(): void
    {
        $actor = $this->actor();
        $core = $this->mock(CoreIdentity::class);
        $core->shouldReceive('accountStatus')->once()->andThrow(new HttpException(503));
        $this->denied(fn () => app(RepositoryProvisioning::class)->request($actor, 1, 'request-key-00005', 'Demo', $core), 503);
        $this->assertSame(0, DB::table('repositories')->where('owner_id', $actor->id)->count());
        $this->assertSame(0, DB::table('repository_grants')->where('user_id', $actor->id)->count());
    }

    public function test_invalid_inputs_and_inactive_actor_are_rejected_without_core_calls(): void
    {
        $actor = $this->actor();
        $core = $this->mock(CoreIdentity::class);
        $core->shouldNotReceive('accountStatus');
        $service = app(RepositoryProvisioning::class);
        foreach (['', "bad\nname", str_repeat('a', 121)] as $name) {
            $this->denied(fn () => $service->request($actor, 1, 'request-key-00006', $name, $core), 422);
        }
        $this->denied(fn () => $service->request($actor, 1, '../bad', 'Demo', $core), 422);
        $actor->active = false;
        $actor->save();
        $this->denied(fn () => $service->request($actor, 1, 'request-key-00006', 'Demo', $core), 403);
    }

    public function test_pending_limit_blocks_new_work_but_preserves_idempotent_replays(): void
    {
        $actor = $this->actor();
        $core = $this->mock(CoreIdentity::class);
        $core->shouldReceive('accountStatus')->times(34);
        $service = app(RepositoryProvisioning::class);
        for ($i = 0; $i < 32; $i++) {
            $service->request($actor, 1, 'pending-request-'.str_pad((string) $i, 4, '0', STR_PAD_LEFT), 'Demo', $core);
        }
        $this->denied(fn () => $service->request($actor, 1, 'pending-request-0032', 'Demo', $core), 429);
        $replay = $service->request($actor, 1, 'pending-request-0000', 'Demo', $core);
        $this->assertFalse($replay['created']);
        $this->assertSame(32, DB::table('repository_provision_requests')->where('actor_id', $actor->id)->count());
    }
}
