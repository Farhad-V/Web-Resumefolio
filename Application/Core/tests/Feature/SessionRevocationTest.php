<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\SessionRevocation;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Concerns\AuthenticatesAccounts;
use Tests\TestCase;

class SessionRevocationTest extends TestCase
{
    use AuthenticatesAccounts, DatabaseTransactions;

    public function test_session_list_uses_noncredential_selectors_and_cross_user_revocation_is_denied(): void
    {
        $owner = User::factory()->create();
        $other = User::factory()->create();
        $mine = str_repeat('m', 40);
        $theirs = str_repeat('t', 40);
        foreach ([$mine => $owner, $theirs => $other] as $id => $user) {
            DB::table('sessions')->insert(['id' => $id, 'user_id' => $user->getAuthIdentifier(), 'payload' => '', 'last_activity' => now()->timestamp]);
        }
        $this->signedIn($owner)->get('/account')->assertInertia(fn (Assert $page) => $page->component('PrivateAccount')->where('sessions.0.digest', hash('sha256', $mine))->missing('sessions.0.id')->missing('account.password_hash'));
        $this->post('/account/sessions/'.hash('sha256', $theirs).'/revoke')->assertNotFound();
        $this->post('/account/sessions/'.hash('sha256', $mine).'/revoke')->assertRedirect('/account');
        $this->assertDatabaseMissing('sessions', ['id' => $mine]);
        $this->assertDatabaseHas('sessions', ['id' => $theirs]);
        $this->assertTrue(SessionRevocation::isRevoked($mine));
        $this->assertSame(1, $owner->fresh()->session_generation);
    }

    public function test_logout_tombstone_denies_a_real_session_payload_reinserted_by_a_late_writer(): void
    {
        $user = User::factory()->create();
        $this->post('/login', ['email' => $user->email_normalized, 'password' => 'A synthetic passphrase for tests'])->assertRedirect('/workspace');
        $id = session()->getId();
        $snapshot = (array) DB::table('sessions')->where('id', $id)->sole();
        $this->withCookie(config('session.cookie'), $id)->post('/logout')->assertRedirect('/');
        $this->assertTrue(SessionRevocation::isRevoked($id));
        DB::table('sessions')->updateOrInsert(['id' => $id], $snapshot);
        Auth::forgetGuards();
        $this->withCookie(config('session.cookie'), $id)->get('/workspace')->assertRedirect('/login');
        $this->assertGuest();
    }

    public function test_revoke_all_preserves_other_accounts_and_rejects_old_generations_after_row_resurrection(): void
    {
        $user = User::factory()->create();
        $other = User::factory()->create();
        $this->post('/login', ['email' => $user->email_normalized, 'password' => 'A synthetic passphrase for tests']);
        $id = session()->getId();
        $snapshot = (array) DB::table('sessions')->where('id', $id)->sole();
        DB::table('sessions')->insert(['id' => 'unrelated-session', 'user_id' => $other->getAuthIdentifier(), 'payload' => '', 'last_activity' => now()->timestamp]);
        $this->withCookie(config('session.cookie'), $id)->delete('/account/sessions')->assertRedirect('/login');
        $this->assertSame(2, $user->fresh()->session_generation);
        $this->assertDatabaseHas('sessions', ['id' => 'unrelated-session']);
        DB::table('sessions')->updateOrInsert(['id' => $id], $snapshot);
        Auth::forgetGuards();
        $this->withCookie(config('session.cookie'), $id)->get('/profile')->assertRedirect('/login');
        $this->assertGuest();
    }

    public function test_revocation_requires_recent_authentication_and_rejects_actor_fields(): void
    {
        $user = User::factory()->create();
        $this->signedIn($user)->withSession(['auth.password_confirmed_at' => now()->timestamp - 900])->deleteJson('/account/sessions')->assertStatus(423);
        $this->signedIn($user)->deleteJson('/account/sessions', ['user_id' => 'another-account'])->assertUnprocessable();
        $this->assertSame(1, $user->fresh()->session_generation);
    }

    public function test_revoked_pending_factor_challenge_cannot_be_completed_after_reactivation(): void
    {
        $user = User::factory()->administrator()->create();
        $this->post('/login', ['email' => $user->email_normalized, 'password' => 'A synthetic passphrase for tests'])->assertRedirect('/two-factor-challenge');
        DB::table('users')->where('id', $user->id)->update(['session_generation' => 2]);
        $this->post('/two-factor-challenge', ['recovery_code' => 'synthetic-one-use-recovery-code'])->assertSessionHasErrors('code');
        $this->assertGuest();
        $this->assertContains('synthetic-one-use-recovery-code', $user->fresh()->recoveryCodes());
    }

    public function test_factor_challenge_survives_encrypted_json_database_session_round_trip(): void
    {
        $user = User::factory()->administrator()->create();
        $this->post('/login', ['email' => $user->email_normalized, 'password' => 'A synthetic passphrase for tests'])->assertRedirect('/two-factor-challenge');
        $id = session()->getId();
        $this->assertSame($user->getAuthIdentifier(), session('login.id'));
        $store = app('session')->driver();
        $store->save();
        $store->flush();
        $store->start();
        $this->assertSame($user->getAuthIdentifier(), $store->get('login.id'));
        Auth::forgetGuards();
        $this->withCookie(config('session.cookie'), $id)->post('/two-factor-challenge', ['recovery_code' => 'synthetic-one-use-recovery-code'])->assertRedirect('/workspace');
        $this->withCookie(config('session.cookie'), session()->getId())->get('/admin/accounts')->assertOk();
        $this->assertNotContains('synthetic-one-use-recovery-code', $user->fresh()->recoveryCodes());
    }

    public function test_cleanup_removes_only_expired_session_tombstones(): void
    {
        DB::table('session_revocations')->insert([
            ['session_hash' => hash('sha256', 'expired', true), 'expires_at' => now()->subSecond()],
            ['session_hash' => hash('sha256', 'still-protected', true), 'expires_at' => now()->addHour()],
        ]);
        $this->artisan('core:prune-session-revocations')->assertSuccessful();
        $this->assertDatabaseMissing('session_revocations', ['session_hash' => hash('sha256', 'expired', true)]);
        $this->assertDatabaseHas('session_revocations', ['session_hash' => hash('sha256', 'still-protected', true)]);
    }
}
