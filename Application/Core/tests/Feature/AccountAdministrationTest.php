<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\AccountAdministration;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Password;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\Concerns\AuthenticatesAccounts;
use Tests\TestCase;

class AccountAdministrationTest extends TestCase
{
    use AuthenticatesAccounts, DatabaseTransactions;

    public function test_regular_missing_factor_stale_and_suspended_administrators_cannot_manage_accounts(): void
    {
        $target = User::factory()->create();
        $path = '/admin/accounts/'.$target->getAuthIdentifier().'/administrator';
        $this->signedIn(User::factory()->create())->postJson($path, ['expectedVersion' => 1, 'isAdmin' => true])->assertForbidden();
        $admin = User::factory()->administrator()->create();
        $this->signedIn($admin)->get('/admin/accounts')->assertRedirect('/login');
        $this->signedIn($admin, true)->withSession(['auth.password_confirmed_at' => now()->timestamp - 900])->postJson($path, ['expectedVersion' => 1, 'isAdmin' => true])->assertStatus(423);
        $this->signedIn($admin, true);
        DB::table('users')->where('id', $admin->id)->update(['is_admin' => false]);
        $this->get('/admin/accounts')->assertForbidden();
        $suspended = User::factory()->administrator()->create(['state' => 'suspended']);
        $this->signedIn($suspended, true)->postJson($path, ['expectedVersion' => 1, 'isAdmin' => true])->assertForbidden();
        $this->assertFalse($target->fresh()->is_admin);
        $this->assertDatabaseCount('audit_events', 0);
    }

    public function test_role_assignment_is_versioned_audited_and_grants_no_forge_or_private_content_access(): void
    {
        $admin = User::factory()->administrator()->create();
        $target = User::factory()->create();
        $this->signedIn($admin, true)->post('/admin/accounts/'.$target->getAuthIdentifier().'/administrator', ['expectedVersion' => 1, 'isAdmin' => true])->assertRedirect('/admin/accounts');
        $this->assertAuthenticatedAs($admin);
        $target->refresh();
        $this->assertTrue($target->is_admin);
        $this->assertFalse($target->projectforge_entitlement);
        $this->assertSame(2, $target->version);
        $this->assertSame(2, $target->session_generation);
        $event = DB::table('audit_events')->where('event_type', 'account.administrator_changed')->sole();
        $this->assertSame($admin->id, $event->actor_id);
        $this->assertSame($target->id, $event->resource_id);
        $this->assertEquals(['old_state' => 'active', 'new_state' => 'active', 'old_is_admin' => false, 'new_is_admin' => true, 'version' => 2], json_decode($event->metadata_json, true));
        $this->get('/accounts/'.$target->getAuthIdentifier())->assertNotFound();
        $this->signedIn($target)->get('/workspace')->assertRedirect('/security/two-factor');
    }

    public function test_suspension_and_reactivation_never_restore_old_sessions_or_recovery_tokens(): void
    {
        $admin = User::factory()->administrator()->create();
        $target = User::factory()->create();
        $originalGeneration = $target->session_generation;
        Password::broker('users')->createToken($target);
        DB::table('sessions')->insert(['id' => str_repeat('v', 40), 'user_id' => $target->getAuthIdentifier(), 'payload' => '', 'last_activity' => now()->timestamp]);
        DB::table('sessions')->insert(['id' => str_repeat('a', 40), 'user_id' => $admin->getAuthIdentifier(), 'payload' => '', 'last_activity' => now()->timestamp]);
        $path = '/admin/accounts/'.$target->getAuthIdentifier().'/state';
        $this->signedIn($admin, true)->post($path, ['expectedVersion' => 1, 'state' => 'suspended'])->assertSessionHasNoErrors();
        $this->assertDatabaseMissing('sessions', ['id' => str_repeat('v', 40)]);
        $this->assertDatabaseHas('sessions', ['id' => str_repeat('a', 40)]);
        $this->assertDatabaseMissing('password_reset_tokens', ['email' => $target->email_normalized]);
        $this->post($path, ['expectedVersion' => 2, 'state' => 'active'])->assertSessionHasNoErrors();
        $this->assertSame(3, $target->fresh()->session_generation);
        $this->signedIn($target->fresh())->withSession(['auth.generation' => $originalGeneration])->get('/profile')->assertRedirect('/login');
        $this->assertGuest();
    }

    public function test_stale_role_writes_self_demotion_and_forged_fields_are_denied(): void
    {
        $admin = User::factory()->administrator()->create();
        $target = User::factory()->create();
        $path = '/admin/accounts/'.$target->getAuthIdentifier();
        $this->signedIn($admin, true)->post($path.'/administrator', ['expectedVersion' => 1, 'isAdmin' => true])->assertSessionHasNoErrors();
        $this->postJson($path.'/state', ['expectedVersion' => 1, 'state' => 'disabled'])->assertConflict();
        foreach (['owner_id' => 'other', 'projectforge_entitlement' => true, 'role' => 'root', 'session_generation' => 999] as $field => $value) {
            $this->postJson($path.'/state', ['expectedVersion' => 2, 'state' => 'disabled', $field => $value])->assertUnprocessable();
        }
        $this->postJson('/admin/accounts/'.$admin->getAuthIdentifier().'/administrator', ['expectedVersion' => 1, 'isAdmin' => false])->assertForbidden();
        $this->postJson('/admin/accounts/'.$admin->getAuthIdentifier().'/state', ['expectedVersion' => 1, 'state' => 'disabled'])->assertForbidden();
        $this->assertSame('active', $target->fresh()->state);
        $this->assertSame(2, $target->fresh()->version);
        $this->assertSame(1, DB::table('audit_events')->where('outcome', 'accepted')->count());
        $this->assertSame(7, DB::table('audit_events')->where('event_type', 'account.administration_rejected')->where('outcome', 'denied')->count());
    }

    public function test_invited_accounts_cannot_be_activated_or_promoted_through_administration(): void
    {
        $admin = User::factory()->administrator()->create();
        $target = User::factory()->create(['state' => 'invited', 'password_hash' => null]);
        $path = '/admin/accounts/'.$target->getAuthIdentifier();
        $this->signedIn($admin, true)->postJson($path.'/state', ['expectedVersion' => 1, 'state' => 'active'])->assertUnprocessable();
        $this->postJson($path.'/administrator', ['expectedVersion' => 1, 'isAdmin' => true])->assertUnprocessable();
        $this->post($path.'/state', ['expectedVersion' => 1, 'state' => 'disabled'])->assertSessionHasNoErrors();
        $this->assertFalse($target->fresh()->is_admin);
        $this->assertSame('disabled', $target->fresh()->state);
    }

    public function test_service_rechecks_revoked_admin_authority_at_the_effect(): void
    {
        $admin = User::factory()->administrator()->create();
        $target = User::factory()->create();
        $context = $this->contextFor($admin);
        DB::table('users')->where('id', $admin->id)->update(['session_generation' => 2]);
        try {
            app(AccountAdministration::class)->change($admin, $target->getAuthIdentifier(), 'administrator', true, 1, $context);
            $this->fail('Revoked session cannot assign administration.');
        } catch (HttpException $exception) {
            $this->assertSame(403, $exception->getStatusCode());
        }
        $this->assertFalse($target->fresh()->is_admin);
    }

    public function test_self_session_revocation_logs_out_and_returns_to_sign_in_without_reentering_administration(): void
    {
        $admin = User::factory()->administrator()->create();
        DB::table('sessions')->insert(['id' => str_repeat('z', 40), 'user_id' => $admin->getAuthIdentifier(), 'payload' => '', 'last_activity' => now()->timestamp]);
        $this->signedIn($admin, true)->post('/admin/accounts/'.$admin->getAuthIdentifier().'/revoke_sessions', ['expectedVersion' => 1])
            ->assertRedirect('/login')->assertSessionHas('status', 'Your account sessions were revoked. Sign in again.');
        $this->assertGuest();
        $current = $admin->fresh();
        $this->assertSame(2, (int) $current->version);
        $this->assertSame(2, (int) $current->session_generation);
        $this->assertTrue($current->is_admin);
        $this->assertSame('active', $current->state);
        $this->assertDatabaseMissing('sessions', ['id' => str_repeat('z', 40)]);
        $this->assertDatabaseHas('audit_events', ['actor_id' => $admin->id, 'resource_id' => $admin->id, 'event_type' => 'account.revoke_sessions_changed']);
        $this->signedIn($current, true)->withSession(['auth.generation' => 1])->get('/workspace')->assertRedirect('/login');
        $this->assertGuest();
    }
}
