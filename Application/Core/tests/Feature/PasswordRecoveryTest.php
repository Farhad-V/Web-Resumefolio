<?php

namespace Tests\Feature;

use App\Jobs\SendPasswordRecovery;
use App\Models\User;
use App\Services\PasswordRecovery;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

class PasswordRecoveryTest extends TestCase
{
    use DatabaseTransactions;

    private const PASSWORD = 'A new unique synthetic recovery passphrase';

    public function test_eligible_unknown_and_disabled_accounts_receive_the_same_public_response(): void
    {
        $active = User::factory()->create();
        $disabled = User::factory()->create(['state' => 'disabled']);
        $message = null;
        foreach ([$active->email_normalized, 'unknown@example.test', $disabled->email_normalized] as $email) {
            $response = $this->from('/forgot-password')->post('/forgot-password', ['email' => $email])->assertRedirect('/forgot-password')->assertSessionHasNoErrors();
            $message ??= session('status');
            $response->assertSessionHas('status', $message);
        }
        $this->assertDatabaseCount('password_reset_tokens', 1);
        $this->assertDatabaseCount('jobs', 1);
        $this->assertDatabaseMissing('password_reset_tokens', ['email' => $disabled->email_normalized]);
    }

    public function test_real_encrypted_queue_delivers_a_usable_one_use_recovery_link_to_mailpit(): void
    {
        $user = User::factory()->create();
        $this->post('/forgot-password', ['email' => $user->email_normalized])->assertSessionHasNoErrors();
        $payload = DB::table('jobs')->sole()->payload;
        $this->assertStringNotContainsString($user->email_normalized, $payload);
        $this->assertInstanceOf(SendPasswordRecovery::class, unserialize(decrypt(json_decode($payload, true)['data']['command'])));
        config(['mail.default' => 'smtp']);
        $job = Queue::connection('database')->pop();
        $job->fire();
        $job->delete();
        $response = Http::timeout(5)->get('http://core-mail:8025/api/v1/search', ['query' => 'to:'.$user->email_normalized])->throw()->json();
        $this->assertSame(1, $response['messages_count']);
        $message = Http::timeout(5)->get('http://core-mail:8025/api/v1/message/'.$response['messages'][0]['ID'])->throw()->json();
        $this->assertSame('Reset your Resumefolio password', $message['Subject']);
        $this->assertSame(1, preg_match('~/reset-password#([^\s]+)~', $message['Text'], $matches));
        parse_str($matches[1], $fragment);
        $this->assertSame($user->email_normalized, $fragment['email']);
        $stored = DB::table('password_reset_tokens')->sole()->token;
        $this->assertNotSame($fragment['token'], $stored);
        $this->assertTrue(Hash::check($fragment['token'], $stored));
        $this->post('/reset-password', [...$fragment, 'password' => self::PASSWORD, 'password_confirmation' => self::PASSWORD])->assertRedirect('/login');
        $this->assertGuest();
        $this->assertTrue(Hash::check(self::PASSWORD, $user->fresh()->password_hash));
        $this->post('/reset-password', [...$fragment, 'password' => self::PASSWORD, 'password_confirmation' => self::PASSWORD])->assertSessionHasErrors('token');
    }

    public function test_queued_recovery_does_not_send_after_account_revocation(): void
    {
        $user = User::factory()->create();

        $this->post('/forgot-password', [
            'email' => $user->email_normalized,
        ])->assertSessionHasNoErrors();

        $payload = json_decode(DB::table('jobs')->sole()->payload, true);
        $job = unserialize(decrypt($payload['data']['command']));

        $this->assertInstanceOf(SendPasswordRecovery::class, $job);

        Mail::mailer('array');

        foreach (['suspended', 'disabled'] as $state) {
            $user->forceFill(['state' => $state])->save();
            $job->handle();
        }

        Password::broker('users')->deleteToken($user);
        $user->forceFill(['state' => 'active'])->save();

        $job->handle();

        $this->assertCount(
            0,
            Mail::getSymfonyTransport()->messages()
        );
    }

    public function test_password_reset_revokes_only_its_accounts_sessions_and_does_not_remove_totp(): void
    {
        $admin = User::factory()->administrator()->create();
        $other = User::factory()->create();
        $token = Password::broker('users')->createToken($admin);
        foreach (['first-session' => $admin, 'second-session' => $admin, 'other-session' => $other] as $id => $user) {
            DB::table('sessions')->insert(['id' => $id, 'user_id' => $user->getAuthIdentifier(), 'payload' => '', 'last_activity' => now()->timestamp]);
        }
        $secret = $admin->two_factor_secret;
        $this->post('/reset-password', ['email' => $admin->email_normalized, 'token' => $token, 'password' => self::PASSWORD, 'password_confirmation' => self::PASSWORD, 'is_admin' => false])->assertRedirect('/login');
        $admin->refresh();
        $this->assertSame($secret, $admin->two_factor_secret);
        $this->assertTrue($admin->is_admin);
        $this->assertSame(2, $admin->version);
        $this->assertDatabaseMissing('sessions', ['id' => 'first-session']);
        $this->assertDatabaseMissing('sessions', ['id' => 'second-session']);
        $this->assertDatabaseHas('sessions', ['id' => 'other-session']);
        $this->assertDatabaseMissing('password_reset_tokens', ['email' => $admin->email_normalized]);
        $this->post('/login', ['email' => $admin->email_normalized, 'password' => 'A synthetic passphrase for tests'])->assertSessionHasErrors('email');
        $this->post('/login', ['email' => $admin->email_normalized, 'password' => self::PASSWORD])->assertRedirect('/two-factor-challenge');
        $this->assertGuest();
    }

    public function test_expiry_at_thirty_minutes_forgery_wrong_recipient_and_suspension_do_not_reset_passwords(): void
    {
        $user = User::factory()->create();
        $other = User::factory()->create();
        $original = $user->password_hash;
        $token = Password::broker('users')->createToken($user);
        $input = ['email' => $user->email_normalized, 'token' => $token, 'password' => self::PASSWORD, 'password_confirmation' => self::PASSWORD];
        $this->post('/reset-password', [...$input, 'token' => str_repeat('0', 64)])->assertSessionHasErrors('token');
        $this->post('/reset-password', [...$input, 'email' => $other->email_normalized])->assertSessionHasErrors('token');
        foreach (['suspended', 'disabled'] as $state) {
            $user->forceFill(['state' => $state])->save();
            $this->post('/reset-password', $input)->assertSessionHasErrors('token');
        }
        $user->forceFill(['state' => 'active'])->save();
        $created = DB::table('password_reset_tokens')->sole()->created_at;
        $this->travelTo(Carbon::parse($created)->addMinutes(30));
        $this->post('/reset-password', $input)->assertSessionHasErrors('token');
        $this->assertSame($original, $user->fresh()->password_hash);
        $this->assertNull(session()->getOldInput('token'));
        $this->assertNull(session()->getOldInput('password'));
        $this->assertDatabaseMissing('audit_events', ['event_type' => 'account.password_reset']);
    }

    public function test_invalid_password_keeps_the_recovery_token_usable_and_queue_failure_rolls_back_request(): void
    {
        $user = User::factory()->create();
        $token = Password::broker('users')->createToken($user);
        foreach (['short', 'passwordpassword', str_repeat('x', 129)] as $password) {
            $this->post('/reset-password', ['email' => $user->email_normalized, 'token' => $token, 'password' => $password, 'password_confirmation' => $password])->assertSessionHasErrors('password');
        }
        $this->assertTrue(Password::broker('users')->tokenExists($user, $token));
        Password::broker('users')->deleteToken($user);
        Queue::shouldReceive('connection')->once()->with('database')->andThrow(new \RuntimeException('Synthetic queue failure'));
        try {
            app(PasswordRecovery::class)->request($user->email_normalized);
            $this->fail('Queue failure must not commit an unsendable token.');
        } catch (\RuntimeException $exception) {
            $this->assertSame('Synthetic queue failure', $exception->getMessage());
        }
        $this->assertDatabaseCount('password_reset_tokens', 0);
        $this->assertDatabaseCount('audit_events', 0);
    }
}
