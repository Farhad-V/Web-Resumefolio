<?php

namespace Tests\Feature;

use App\Identity\CoreIdentity;
use App\Models\IdentityActor;
use App\Services\GitAuthority;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Ramsey\Uuid\Uuid;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

class GitAuthorityTest extends TestCase
{
    use DatabaseTransactions;

    private function fixture(): array
    {
        config(['identity.issuer' => 'https://core.invalid']);
        $actor = new IdentityActor;
        $actor->id = Uuid::uuid7()->getBytes();
        $actor->issuer = config('identity.issuer');
        $actor->core_subject = (string) Uuid::uuid7();
        $actor->active = true;
        $actor->save();
        $repository = Uuid::uuid7();
        DB::table('repositories')->insert(['id' => $repository->getBytes(), 'owner_id' => $actor->id,
            'display_name' => 'Unit synthetic repository', 'storage_key' => (string) $repository, 'state' => 'active', 'created_at' => now(), 'updated_at' => now()]);
        DB::table('repository_grants')->insert(['repository_id' => $repository->getBytes(), 'user_id' => $actor->id, 'role' => 'reader']);

        return [$actor, $repository];
    }

    private function denied(callable $action, int $status): void
    {
        try {
            $action();
            $this->fail('Invalid Git authority cannot admit an operation.');
        } catch (HttpException $e) {
            $this->assertSame($status, $e->getStatusCode());
        }
    }

    public function test_pat_digest_and_current_repository_grants_are_independent_limits(): void
    {
        [$actor, $repository] = $this->fixture();
        $authority = app(GitAuthority::class);
        $pat = $authority->issue($actor, 7, 'write');
        $row = DB::table('git_credentials')->where('id', Uuid::fromString($pat['id'])->getBytes())->sole();
        $this->assertSame(64, strlen($pat['token']));
        $this->assertSame(hash('sha256', $pat['token'], true), $row->token_hash);
        $this->assertEqualsWithDelta(90, now()->diffInDays($row->expires_at, false), 0.001);
        $core = $this->mock(CoreIdentity::class);
        $core->shouldReceive('accountStatus')->with($actor->core_subject, 7)->twice();
        $authority->authorize($pat['token'], (string) $repository, 'read', $core);
        $this->denied(fn () => $authority->authorize($pat['token'], (string) $repository, 'write', $core), 403);
        DB::table('repository_grants')->where('repository_id', $repository->getBytes())->update(['role' => 'writer']);
        $authority->authorize($pat['token'], (string) $repository, 'write', $core);
        $read = $authority->issue($actor, 7, 'read');
        $this->denied(fn () => $authority->authorize($read['token'], (string) $repository, 'write', $core), 403);
        $this->denied(fn () => $authority->authorize($pat['token'], (string) Uuid::uuid7(), 'read', $core), 403);
    }

    public function test_revoked_expired_inactive_and_archived_authority_never_uses_an_old_positive_result(): void
    {
        [$actor, $repository] = $this->fixture();
        $authority = app(GitAuthority::class);
        $pat = $authority->issue($actor, 3, 'read');
        $core = $this->mock(CoreIdentity::class);
        $core->shouldReceive('accountStatus')->once()->with($actor->core_subject, 3);
        $authority->authorize($pat['token'], (string) $repository, 'read', $core);
        $key = Uuid::fromString($pat['id'])->getBytes();
        DB::table('git_credentials')->where('id', $key)->update(['revoked_at' => now()]);
        $this->denied(fn () => $authority->authorize($pat['token'], (string) $repository, 'read', $core), 401);
        DB::table('git_credentials')->where('id', $key)->update(['revoked_at' => null, 'expires_at' => now()->subSecond()]);
        $this->denied(fn () => $authority->authorize($pat['token'], (string) $repository, 'read', $core), 401);
        DB::table('git_credentials')->where('id', $key)->update(['expires_at' => now()->addDay()]);
        $actor->update(['active' => false]);
        $this->denied(fn () => $authority->authorize($pat['token'], (string) $repository, 'read', $core), 403);
        $actor->update(['active' => true]);
        DB::table('repositories')->where('id', $repository->getBytes())->update(['state' => 'archived']);
        $this->denied(fn () => $authority->authorize($pat['token'], (string) $repository, 'read', $core), 403);
    }

    public function test_core_failure_is_not_replaced_by_a_local_grant(): void
    {
        [$actor, $repository] = $this->fixture();
        $authority = app(GitAuthority::class);
        $pat = $authority->issue($actor, 1, 'read');
        $core = $this->mock(CoreIdentity::class);
        $core->shouldReceive('accountStatus')->once()->andReturnUsing(fn () => abort(503));
        $this->denied(fn () => $authority->authorize($pat['token'], (string) $repository, 'read', $core), 503);
    }

    public function test_expiry_during_core_check_cannot_admit_a_late_operation(): void
    {
        $this->freezeTime();
        try {
            [$actor, $repository] = $this->fixture();
            $authority = app(GitAuthority::class);
            $pat = $authority->issue($actor, 1, 'read');
            DB::table('git_credentials')->where('id', Uuid::fromString($pat['id'])->getBytes())->update(['expires_at' => now()->addSecond()]);
            $core = $this->mock(CoreIdentity::class);
            $core->shouldReceive('accountStatus')->once()->andReturnUsing(function () {
                $this->travel(2)->seconds();
            });
            $this->denied(fn () => $authority->authorize($pat['token'], (string) $repository, 'read', $core), 401);
        } finally {
            $this->travelBack();
        }
    }
}
