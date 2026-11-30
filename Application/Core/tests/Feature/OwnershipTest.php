<?php

namespace Tests\Feature;

use App\Models\Profile;
use App\Models\User;
use App\Services\PrivateProfiles;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Inertia\Testing\AssertableInertia as Assert;
use Ramsey\Uuid\Uuid;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\Concerns\AuthenticatesAccounts;
use Tests\TestCase;

class OwnershipTest extends TestCase
{
    use AuthenticatesAccounts, DatabaseTransactions;

    public function test_account_details_are_private_even_from_administrators(): void
    {
        $owner = User::factory()->create();
        $other = User::factory()->create();
        $this->signedIn($owner)->get('/accounts/'.$owner->getAuthIdentifier())->assertOk();
        $this->get('/accounts/'.$other->getAuthIdentifier())->assertNotFound();
        $this->signedIn(User::factory()->administrator()->create(), true)->get('/accounts/'.$owner->getAuthIdentifier())->assertNotFound();
    }

    public function test_profile_reads_and_writes_are_owner_only_including_direct_ids_and_admin_requests(): void
    {
        $owner = User::factory()->create();
        $other = User::factory()->create();
        $profile = Profile::query()->where('owner_id', $owner->id)->sole();
        $id = (string) Uuid::fromBytes($profile->id);
        $entries = [['id' => (string) Uuid::uuid7(), 'text' => 'Private professional achievement']];
        $this->signedIn($owner)->get('/profile')->assertInertia(fn (Assert $page) => $page->component('PrivateProfile')->where('profile.id', $id));
        $this->patch('/profiles/'.$id, ['expectedVersion' => 1, 'entries' => $entries])->assertRedirect('/profiles/'.$id);
        $this->assertSame(['entries' => $entries], $profile->fresh()->content_json);
        foreach ([$other, User::factory()->administrator()->create()] as $intruder) {
            $this->signedIn($intruder, $intruder->is_admin)->get('/profiles/'.$id)->assertNotFound();
            $this->patchJson('/profiles/'.$id, ['expectedVersion' => 2, 'entries' => []])->assertNotFound();
            $this->assertFalse(Gate::forUser($intruder)->allows('update', $profile));
        }
        $this->assertSame(2, $profile->fresh()->version);
        $this->get('/profiles/'.Uuid::uuid7())->assertNotFound();
        $this->get('/profiles/not-a-uuid')->assertNotFound();
    }

    public function test_owner_role_version_and_entry_injection_are_rejected_without_mutation(): void
    {
        $owner = User::factory()->create();
        $profile = Profile::query()->where('owner_id', $owner->id)->sole();
        $id = (string) Uuid::fromBytes($profile->id);
        $this->signedIn($owner);
        foreach (['owner_id' => (string) Uuid::uuid7(), 'is_admin' => true, 'projectforge_entitlement' => true, 'version' => 999, 'userId' => 'another'] as $field => $value) {
            $this->patchJson('/profiles/'.$id, ['expectedVersion' => 1, 'entries' => [], $field => $value])->assertUnprocessable();
        }
        $entry = ['id' => (string) Uuid::uuid7(), 'text' => 'One professional entry'];
        $this->patchJson('/profiles/'.$id, ['expectedVersion' => 1, 'entries' => [$entry, $entry]])->assertUnprocessable();
        $this->patchJson('/profiles/'.$id, ['expectedVersion' => 1, 'entries' => [['id' => 'invalid', 'text' => 'Entry']]])->assertUnprocessable();
        $this->patchJson('/profiles/'.$id, ['expectedVersion' => 1, 'entries' => [['id' => $entry['id'], 'text' => str_repeat('x', 2001)]]])->assertUnprocessable();
        $this->assertSame(1, $profile->fresh()->version);
        $this->assertFalse($owner->fresh()->is_admin);
        $this->assertFalse($owner->fresh()->projectforge_entitlement);
        $this->assertDatabaseCount('audit_events', 0);
    }

    public function test_stale_profile_update_is_a_conflict_and_entry_order_is_preserved(): void
    {
        $owner = User::factory()->create();
        $profile = Profile::query()->where('owner_id', $owner->id)->sole();
        $id = (string) Uuid::fromBytes($profile->id);
        $entries = [['id' => (string) Uuid::uuid7(), 'text' => '<script>plain text only</script>'], ['id' => (string) Uuid::uuid7(), 'text' => 'Second entry']];
        $this->signedIn($owner)->patch('/profiles/'.$id, ['expectedVersion' => 1, 'entries' => $entries])->assertSessionHasNoErrors();
        $this->patchJson('/profiles/'.$id, ['expectedVersion' => 1, 'entries' => []])->assertConflict();
        $this->assertSame($entries, $profile->fresh()->content_json['entries']);
        $this->patch('/profiles/'.$id, ['expectedVersion' => 2, 'entries' => array_reverse($entries)])->assertSessionHasNoErrors();
        $this->assertSame(array_reverse($entries), $profile->fresh()->content_json['entries']);
        $this->patch('/profiles/'.$id, ['expectedVersion' => 3, 'entries' => []])->assertSessionHasNoErrors();
        $this->assertSame([], $profile->fresh()->content_json['entries']);
    }

    public function test_a_previously_authorized_profile_writer_cannot_write_after_session_generation_changes(): void
    {
        $owner = User::factory()->create();
        $profile = Profile::query()->where('owner_id', $owner->id)->sole();
        $context = $this->contextFor($owner);
        DB::table('users')->where('id', $owner->id)->update(['session_generation' => 2]);
        try {
            app(PrivateProfiles::class)->update($owner, (string) Uuid::fromBytes($profile->id), 1, [], $context);
            $this->fail('Revoked authority must be checked again inside the write lock.');
        } catch (HttpException $exception) {
            $this->assertSame(403, $exception->getStatusCode());
        }
        $this->assertSame(1, $profile->fresh()->version);
        $this->assertDatabaseCount('audit_events', 0);
    }
}
