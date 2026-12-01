<?php

namespace Tests\Feature;

use App\Services\GitNativeAdmission;
use App\Services\GitRecoveryInventory;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Ramsey\Uuid\Uuid;
use Tests\TestCase;

class GitRecoveryInventoryTest extends TestCase
{
    use DatabaseTransactions;

    private function fixture(): array
    {
        $actor = Uuid::uuid7()->getBytes();
        $repo = (string) Uuid::uuid7();
        $operation = (string) Uuid::uuid7();
        config(['git_broker.enabled' => true, 'git_broker.signing_key' => str_repeat('a', 64)]);
        DB::table('identity_actors')->insert(['id' => $actor, 'issuer' => 'https://recovery.invalid', 'core_subject' => (string) Uuid::uuid7(), 'active' => true]);
        DB::table('repositories')->insert(['id' => Uuid::fromString($repo)->getBytes(), 'owner_id' => $actor, 'display_name' => 'Recovery inventory', 'storage_key' => $repo, 'state' => 'active']);
        DB::table('git_native_stores')->insert(['repository_id' => Uuid::fromString($repo)->getBytes(), 'filesystem_uuid' => Uuid::uuid7()->getBytes(), 'epoch' => Uuid::uuid7()->getBytes(), 'project_id' => 900041, 'enabled' => true]);
        $ticket = app(GitNativeAdmission::class)->issue($operation, $repo, 1024, 4096);

        return [$repo, $operation, $ticket];
    }

    public function test_inventory_preserves_real_rows_and_exposes_native_bindings_without_credentials(): void
    {
        [$repo, $operation, $ticket] = $this->fixture();
        $tables = ['git_storage_global', 'git_storage_accounts', 'git_storage_operations', 'git_native_stores', 'git_native_admissions'];
        $before = array_map(fn ($name) => DB::table($name)->get()->map(fn ($row) => (array) $row)->all(), $tables);
        $result = app(GitRecoveryInventory::class)->inspect($repo);
        $this->assertSame('forge-recovery-inventory', $result['kind']);
        $this->assertSame('allocated', $result['measurementKind']);
        $this->assertSame(1024, $result['usedBytes']);
        $this->assertSame(4096, $result['reservedBytes']);
        $this->assertSame($operation, $result['operations'][0]['operationId']);
        $this->assertSame(hash('sha256', base64_decode($ticket['payload'])), $result['operations'][0]['ticketDigest']);
        $this->assertSame(900041, $result['store']['projectId']);
        $this->assertFalse($result['admissionEnabled']);
        $this->assertSame($before, array_map(fn ($name) => DB::table($name)->get()->map(fn ($row) => (array) $row)->all(), $tables));
        $encoded = json_encode($result, JSON_THROW_ON_ERROR);
        $this->assertStringNotContainsString('signing_key', $encoded);
        $this->assertStringNotContainsString($ticket['signature'], $encoded);
    }

    public function test_missing_binding_is_visible_instead_of_silently_excluding_its_operation(): void
    {
        [$repo, $operation] = $this->fixture();
        DB::table('git_native_admissions')->delete();
        $result = app(GitRecoveryInventory::class)->inspect($repo);
        $this->assertSame($operation, $result['operations'][0]['operationId']);
        $this->assertNull($result['operations'][0]['ticketDigest']);
        $this->assertSame(4096, $result['reservedBytes']);
    }

    public function test_recovery_inventory_command_requires_an_explicit_matching_local_test_target(): void
    {
        [$repo] = $this->fixture();
        $this->artisan('git:inspect-reservations', ['repository' => $repo, '--recovery' => true])->assertFailed();
        $this->artisan('git:inspect-reservations', ['repository' => $repo, '--recovery' => true, '--environment' => 'testing', '--database' => 'projectforge_test'])
            ->expectsOutput(json_encode(app(GitRecoveryInventory::class)->inspect($repo), JSON_THROW_ON_ERROR))->assertSuccessful();
        config(['app.env' => 'production']);
        $this->app->instance('env', 'production');
        $this->artisan('git:inspect-reservations', ['repository' => $repo, '--recovery' => true, '--environment' => 'production', '--database' => 'projectforge_test'])->assertFailed();
    }
}
