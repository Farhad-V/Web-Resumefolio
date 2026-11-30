<?php

namespace Tests\Feature;

use App\Auth\SessionAuthentication;
use App\Auth\SessionContext;
use App\Models\User;
use App\Services\AccountInvitations;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;
use Inertia\Testing\AssertableInertia as Assert;
use PragmaRX\Google2FA\Google2FA;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\Concerns\AuthenticatesAccounts;
use Tests\TestCase;

class AuthenticationTest extends TestCase
{
    use AuthenticatesAccounts, DatabaseTransactions;

    private const PASSWORD = 'A synthetic passphrase for tests';

    public function test_active_invited_user_can_log_in_without_public_registration(): void
    {
        $user = User::factory()->create();
        $this->post('/login', ['email' => $user->email_normalized, 'password' => 'A synthetic passphrase for tests'])->assertRedirect('/workspace');
        $this->assertAuthenticatedAs($user);
        $this->get('/workspace')->assertOk();
        $this->get('/register')->assertNotFound();
        $this->post('/register')->assertNotFound();
    }

    public function test_login_normalizes_email_rotates_session_and_logout_ends_access(): void
    {
        $user = User::factory()->create(['email_normalized' => 'login@example.test']);
        $this->get('/login')->assertOk()->assertInertia(fn (Assert $page) => $page->component('AuthForm')->where('mode', 'login'));
        $oldId = session()->getId();
        $this->post('/login', ['email' => 'LOGIN@example.test', 'password' => self::PASSWORD])->assertRedirect('/workspace');
        $this->assertNotSame($oldId, session()->getId());
        $this->assertSame($user->getAuthIdentifier(), session(Auth::guard()->getName()));
        $this->post('/logout')->assertRedirect('/');
        $this->assertGuest();
        $this->get('/workspace')->assertRedirect('/login');
    }

    public function test_wrong_credentials_unknown_invited_suspended_and_disabled_accounts_share_a_generic_denial(): void
    {
        foreach (['active', 'invited', 'suspended', 'disabled'] as $state) {
            $user = User::factory()->create(['state' => $state, 'password_hash' => $state === 'invited' ? null : Hash::make(self::PASSWORD)]);
            $this->post('/login', ['email' => $user->email_normalized, 'password' => $state === 'active' ? 'incorrect' : self::PASSWORD])->assertSessionHasErrors(['email' => 'The email or password is incorrect.']);
            $this->assertGuest();
        }
        $this->post('/login', ['email' => 'unknown@example.test', 'password' => self::PASSWORD])->assertSessionHasErrors(['email' => 'The email or password is incorrect.']);
        $this->assertNull(session()->getOldInput('password'));
    }

    public function test_login_throttles_five_failures_per_normalized_account_and_recovers_after_fifteen_minutes(): void
    {
        $this->freezeTime();
        $user = User::factory()->create(['email_normalized' => 'limited@example.test']);
        for ($index = 0; $index < 5; $index++) {
            $this->post('/login', ['email' => 'LIMITED@example.test', 'password' => 'incorrect'])->assertSessionHasErrors('email');
        }
        $this->post('/login', ['email' => $user->email_normalized, 'password' => self::PASSWORD])->assertTooManyRequests();
        $this->travel(901)->seconds();
        $this->post('/login', ['email' => $user->email_normalized, 'password' => self::PASSWORD])->assertRedirect('/workspace');
    }

    public function test_login_limits_thirty_failed_accounts_per_ip(): void
    {
        for ($index = 0; $index < 30; $index++) {
            $this->post('/login', ['email' => 'absent-'.$index.'@example.test', 'password' => 'incorrect'])->assertSessionHasErrors('email');
        }
        $this->post('/login', ['email' => 'another@example.test', 'password' => self::PASSWORD])->assertTooManyRequests();
    }

    public function test_admin_password_alone_cannot_enter_workspace_or_issue_invites_and_setup_is_confirmed_once(): void
    {
        $admin = User::factory()->create(['is_admin' => true]);
        $this->post('/login', ['email' => $admin->email_normalized, 'password' => self::PASSWORD])->assertRedirect('/security/two-factor');
        $this->get('/workspace')->assertRedirect('/security/two-factor');
        $this->post('/admin/invitations', ['email' => 'denied@example.test'])->assertRedirect('/security/two-factor');
        $this->get('/security/two-factor')->assertOk();
        $this->post('/user/two-factor-authentication')->assertRedirect('/security/two-factor');
        $admin->refresh();
        $secret = decrypt($admin->two_factor_secret);
        $this->assertNotSame($secret, $admin->two_factor_secret);
        $this->assertFalse($admin->hasEnabledTwoFactorAuthentication());
        $this->get('/security/two-factor')->assertInertia(fn (Assert $page) => $page->where('secret', $secret)->where('enabled', false));
        $this->postJson('/user/confirmed-two-factor-authentication', ['code' => '000000'])->assertUnprocessable();
        $code = (new Google2FA)->getCurrentOtp($secret);
        $response = $this->postJson('/user/confirmed-two-factor-authentication', ['code' => $code])->assertOk()->assertJsonCount(8, 'recovery_codes');
        $this->assertCount(8, array_unique($response->json('recovery_codes')));
        $this->assertTrue($admin->fresh()->hasEnabledTwoFactorAuthentication());
        $this->get('/workspace')->assertOk();
        $this->get('/security/two-factor')->assertInertia(fn (Assert $page) => $page->where('secret', null)->where('qr', null)->missing('recovery_codes'));
        $this->postJson('/user/confirmed-two-factor-authentication', ['code' => $code])->assertConflict();
        $this->get('/user/two-factor-recovery-codes')->assertStatus(405);
        $this->get('/user/two-factor-secret-key')->assertNotFound();
        $this->delete('/user/two-factor-authentication')->assertForbidden();
        $this->assertDatabaseCount('invitations', 0);
    }

    public function test_confirmed_admin_requires_a_valid_totp_challenge_before_authentication(): void
    {
        $admin = User::factory()->administrator()->create();
        $this->post('/login', ['email' => $admin->email_normalized, 'password' => self::PASSWORD])->assertRedirect('/two-factor-challenge');
        $this->assertGuest();
        $this->get('/two-factor-challenge')->assertOk();
        $this->post('/two-factor-challenge', ['code' => '000000'])->assertSessionHasErrors('code');
        $this->assertGuest();
        $this->post('/two-factor-challenge', ['code' => (new Google2FA)->getCurrentOtp(decrypt($admin->two_factor_secret))])->assertRedirect('/workspace');
        $this->assertAuthenticatedAs($admin);
        $this->get('/admin/invitations')->assertOk();
        $this->assertNull(session('login.id'));
        $this->assertNull(session()->getOldInput('code'));
    }

    public function test_factor_challenge_is_bound_to_current_account_password_and_five_minute_context(): void
    {
        foreach (['expired', 'disabled', 'password_changed'] as $failure) {
            $admin = User::factory()->administrator()->create();
            $this->post('/login', ['email' => $admin->email_normalized, 'password' => self::PASSWORD])->assertRedirect('/two-factor-challenge');
            if ($failure === 'expired') {
                $this->withSession(['login.started_at' => now()->timestamp - 300]);
            } elseif ($failure === 'disabled') {
                $admin->forceFill(['state' => 'disabled'])->save();
            } else {
                $admin->forceFill(['password_hash' => Hash::make('Another synthetic passphrase')])->save();
            }
            $this->post('/two-factor-challenge', ['recovery_code' => 'synthetic-one-use-recovery-code'])->assertSessionHasErrors('code');
            $this->assertGuest();
        }
    }

    public function test_recovery_factor_code_is_single_use_and_new_codes_invalidate_the_old_set(): void
    {
        $admin = User::factory()->administrator()->create();
        $this->post('/login', ['email' => $admin->email_normalized, 'password' => self::PASSWORD]);
        $this->post('/two-factor-challenge', ['recovery_code' => 'synthetic-one-use-recovery-code'])->assertRedirect('/workspace');
        $this->assertNotContains('synthetic-one-use-recovery-code', $admin->fresh()->recoveryCodes());
        $newCodes = $this->postJson('/user/two-factor-recovery-codes')->assertOk()->json('recovery_codes');
        $this->assertCount(8, $newCodes);
        $this->post('/logout');
        $this->post('/login', ['email' => $admin->email_normalized, 'password' => self::PASSWORD]);
        $this->post('/two-factor-challenge', ['recovery_code' => 'synthetic-one-use-recovery-code'])->assertSessionHasErrors('code');
        $this->post('/two-factor-challenge', ['recovery_code' => $newCodes[0]])->assertRedirect('/workspace');
        $this->assertNull(session()->getOldInput('recovery_code'));
    }

    public function test_optional_user_factor_can_be_disabled_but_missing_proof_never_bypasses_a_confirmed_factor(): void
    {
        $user = User::factory()->administrator()->create(['is_admin' => false]);
        $this->signedIn($user)->get('/workspace')->assertRedirect('/login');
        $this->signedIn($user, true)->delete('/user/two-factor-authentication')->assertRedirect('/security/two-factor');
        $this->assertNull($user->fresh()->two_factor_secret);
        $this->get('/workspace')->assertOk();
    }

    public function test_sensitive_actions_require_password_confirmation_at_the_exact_fifteen_minute_boundary(): void
    {
        $admin = User::factory()->administrator()->create();
        $this->signedIn($admin, true)->withSession(['auth.password_confirmed_at' => now()->timestamp - 900]);
        $this->postJson('/admin/invitations', ['email' => 'recent@example.test'])->assertStatus(423);
        $this->postJson('/user/two-factor-recovery-codes')->assertStatus(423);
        $this->get('/admin/invitations')->assertRedirect('/user/confirm-password');
        $this->post('/user/confirm-password', ['password' => 'wrong'])->assertSessionHasErrors('password');
        $this->post('/user/confirm-password', ['password' => self::PASSWORD])->assertRedirect('/security/two-factor');
        $this->post('/admin/invitations', ['email' => 'recent@example.test'])->assertSessionHasNoErrors();
        $this->assertDatabaseCount('invitations', 1);
    }

    public function test_current_state_password_changes_idle_and_absolute_expiry_end_sessions(): void
    {
        foreach (['disabled', 'password_changed', 'idle', 'absolute'] as $failure) {
            $user = User::factory()->create();
            $this->signedIn($user);
            if ($failure === 'disabled') {
                DB::table('users')->where('id', $user->id)->update(['state' => 'disabled']);
            } elseif ($failure === 'password_changed') {
                DB::table('users')->where('id', $user->id)->update(['password_hash' => Hash::make('Changed synthetic passphrase')]);
            } elseif ($failure === 'idle') {
                $this->withSession(['auth.last_seen_at' => now()->timestamp - 7200]);
            } else {
                $this->withSession(['auth.started_at' => now()->timestamp - 43200]);
            }
            $this->get('/workspace')->assertRedirect('/login');
            $this->assertGuest();
        }
    }

    public function test_remember_me_and_unreviewed_fortify_routes_are_not_available(): void
    {
        $user = User::factory()->create();
        $this->post('/login', ['email' => $user->email_normalized, 'password' => self::PASSWORD, 'remember' => true])->assertSessionHasErrors('remember');
        $this->assertGuest();
        foreach (['/register', '/signup', '/user/profile-information', '/user/two-factor-qr-code', '/passkeys'] as $path) {
            $this->get($path)->assertNotFound();
        }
    }

    public function test_factor_challenge_attempts_are_bounded_and_do_not_flash_recovery_codes(): void
    {
        $admin = User::factory()->administrator()->create();
        $this->post('/login', ['email' => $admin->email_normalized, 'password' => self::PASSWORD]);
        for ($index = 0; $index < 5; $index++) {
            $this->post('/two-factor-challenge', ['recovery_code' => 'invalid-synthetic-code'])->assertSessionHasErrors('code');
        }
        $this->post('/two-factor-challenge', ['recovery_code' => 'synthetic-one-use-recovery-code'])->assertTooManyRequests();
        $this->assertGuest();
        $this->assertNull(session()->getOldInput('recovery_code'));
    }

    public function test_invitation_effect_rechecks_factor_password_and_recent_context_inside_the_transaction(): void
    {
        foreach (['factor_changed', 'password_changed', 'expired'] as $failure) {
            $admin = User::factory()->administrator()->create();
            $factor = SessionAuthentication::factorFingerprint($admin);
            $password = hash('sha256', $admin->password_hash);
            if ($failure === 'factor_changed') {
                DB::table('users')->where('id', $admin->id)->update(['two_factor_secret' => encrypt('NEWUNUSEDSECRETFORTEST')]);
            } elseif ($failure === 'password_changed') {
                DB::table('users')->where('id', $admin->id)->update(['password_hash' => Hash::make('Changed synthetic passphrase')]);
            }
            try {
                app(AccountInvitations::class)->invite($admin, 'not-issued@example.test', new SessionContext((int) $admin->session_generation, $password, $factor, now()->timestamp - ($failure === 'expired' ? 900 : 0), now()->timestamp, now()->timestamp));
                $this->fail('Stale authority must not issue an invitation.');
            } catch (HttpException $exception) {
                $this->assertSame(403, $exception->getStatusCode());
            }
        }
        $this->assertDatabaseCount('invitations', 0);
        $this->assertDatabaseCount('jobs', 0);
    }

    public function test_invitation_email_activation_login_and_ordinary_workspace_admission_form_one_journey(): void
    {
        $admin = User::factory()->administrator()->create();
        $this->signedIn($admin, true)->post('/admin/invitations', ['email' => 'journey@example.test'])->assertSessionHasNoErrors();
        $job = Queue::connection('database')->pop();
        $job->fire();
        $job->delete();
        $message = Mail::getSymfonyTransport()->messages()->first()->getOriginalMessage()->getTextBody();
        $this->assertSame(1, preg_match('~/activate#([a-f0-9]{64})~', $message, $matches));
        $this->post('/logout');
        $this->post('/activate', ['token' => $matches[1], 'password' => 'The invited synthetic passphrase', 'password_confirmation' => 'The invited synthetic passphrase'])->assertRedirect('/login');
        $this->post('/login', ['email' => 'journey@example.test', 'password' => 'The invited synthetic passphrase'])->assertRedirect('/workspace');
        $this->get('/workspace')->assertInertia(fn (Assert $page) => $page->component('Workspace')->where('canInvite', false));
        $this->post('/admin/invitations', ['email' => 'not-authorized@example.test'])->assertForbidden();
    }
}
