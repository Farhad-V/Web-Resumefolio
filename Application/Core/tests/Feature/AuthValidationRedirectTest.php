<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\AuthenticatesAccounts;
use Tests\TestCase;

class AuthValidationRedirectTest extends TestCase
{
    use AuthenticatesAccounts, DatabaseTransactions;

    public static function publicForms(): array
    {
        return [
            ['/login', ['email' => 'invalid', 'password' => 'synthetic'], 'email'],
            ['/forgot-password', ['email' => 'invalid'], 'email'],
            ['/reset-password', ['email' => 'person@example.test', 'password' => 'A valid synthetic passphrase', 'password_confirmation' => 'A valid synthetic passphrase'], 'token'],
            ['/two-factor-challenge', ['recovery_code' => 'invalid-synthetic-code'], 'code'],
            ['/activate', ['token' => 'invalid', 'password' => 'A valid synthetic passphrase', 'password_confirmation' => 'A valid synthetic passphrase'], 'token'],
        ];
    }

    #[DataProvider('publicForms')]
    public function test_public_form_validation_uses_its_own_receiving_page(string $path, array $data, string $field): void
    {
        $this->withSession(['_previous.url' => '/workspace']);
        $this->post($path, $data)->assertRedirect($path)->assertSessionHasErrors($field);
        $this->withHeader('Referer', 'https://untrusted.invalid/elsewhere')->post($path, $data)->assertRedirect($path);
        $this->postJson($path, $data)->assertUnprocessable()->assertJsonValidationErrors($field);
        foreach (['password', 'password_confirmation', 'recovery_code', 'token'] as $secret) {
            $this->assertNull(session()->getOldInput($secret));
        }
    }

    public function test_invalid_factor_stays_on_the_challenge_without_referrer_and_valid_context_still_works(): void
    {
        $admin = User::factory()->administrator()->create();
        $this->post('/login', ['email' => $admin->email_normalized, 'password' => 'A synthetic passphrase for tests'])->assertRedirect('/two-factor-challenge');
        $this->withSession(['_previous.url' => '/login'])->withHeaders(['X-Inertia' => 'true', 'X-Requested-With' => 'XMLHttpRequest', 'Accept' => 'text/html'])
            ->post('/two-factor-challenge', ['recovery_code' => 'invalid-synthetic-code'])
            ->assertRedirect('/two-factor-challenge')->assertSessionHasErrors('code');
        $this->assertGuest();
        $this->assertSame($admin->getAuthIdentifier(), session('login.id'));
        $this->assertNull(session()->getOldInput('recovery_code'));
        $this->post('/two-factor-challenge', ['recovery_code' => 'synthetic-one-use-recovery-code'])->assertRedirect('/workspace');
        $this->assertAuthenticatedAs($admin);
    }

    public function test_wrong_confirmation_returns_to_confirmation_and_keeps_authority_unchanged(): void
    {
        $user = User::factory()->create();
        $this->signedIn($user)->withSession(['_previous.url' => '/workspace'])->post('/user/confirm-password', ['password' => 'incorrect-synthetic'])
            ->assertRedirect('/user/confirm-password')->assertSessionHasErrors('password');
        $this->assertAuthenticatedAs($user);
        $this->assertNull(session()->getOldInput('password'));
        $this->postJson('/user/confirm-password', ['password' => 'incorrect-synthetic'])->assertUnprocessable()->assertJsonValidationErrors('password');
        $this->assertSame(1, (int) $user->fresh()->session_generation);
    }

    public function test_invitation_feedback_uses_its_own_page_after_another_session_read(): void
    {
        $admin = User::factory()->administrator()->create();
        $this->signedIn($admin, true)->withSession(['_previous.url' => '/admin/accounts']);
        $this->post('/admin/invitations', ['email' => 'invalid'])->assertRedirect('/admin/invitations')->assertSessionHasErrors('email');
        $this->withHeader('Referer', 'https://untrusted.invalid/elsewhere')->post('/admin/invitations', ['email' => 'invalid'])->assertRedirect('/admin/invitations');
        $this->postJson('/admin/invitations', ['email' => 'invalid'])->assertUnprocessable()->assertJsonValidationErrors('email');
        $this->post('/admin/invitations', ['email' => 'invitation-feedback@example.test'])->assertRedirect('/admin/invitations')->assertSessionHas('status');
        $this->post('/admin/invitations', ['email' => 'invitation-feedback@example.test'])->assertRedirect('/admin/invitations')->assertSessionHasErrors('email');
        $this->assertDatabaseCount('invitations', 1);
        $this->assertDatabaseCount('jobs', 1);
    }
}
