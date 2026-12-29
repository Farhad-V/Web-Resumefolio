<?php

namespace Tests\Feature;

use App\Jobs\SendAccountInvitation;
use App\Models\User;
use App\Services\AccountAdministration;
use App\Services\AccountInvitations;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;
use Inertia\Testing\AssertableInertia as Assert;
use Ramsey\Uuid\Uuid;
use Tests\Concerns\AuthenticatesAccounts;
use Tests\TestCase;

class AccountInvitationTest extends TestCase
{
    use AuthenticatesAccounts, DatabaseTransactions;

    private const PASSWORD = 'A unique synthetic passphrase 2026';

    public function test_administrator_invites_without_granting_privilege_and_queues_encrypted_mail(): void
    {
        $this->freezeTime();
        $admin = User::factory()->administrator()->create();
        $this->signedIn($admin, true)->get('/admin/invitations')->assertOk()->assertInertia(fn (Assert $page) => $page->component('InviteAccount'));
        $this->from('/admin/invitations')->post('/admin/invitations', ['email' => 'Invitee@Example.test'])->assertRedirect('/admin/invitations')->assertSessionHas('status');
        $user = DB::table('users')->where('email_normalized', 'invitee@example.test')->first();
        $this->assertSame('invited', $user->state);
        $this->assertNull($user->password_hash);
        $this->assertSame(0, $user->is_admin);
        $this->assertSame(0, $user->projectforge_entitlement);
        $this->assertSame(16, strlen($user->id));
        $this->assertDatabaseHas('audit_events', ['event_type' => 'account.invited', 'actor_id' => $admin->id, 'resource_id' => $user->id]);
        $invitation = DB::table('invitations')->where('user_id', $user->id)->first();
        $this->assertSame(now()->addHours(72)->format('Y-m-d H:i:s.u'), $invitation->expires_at);
        $payload = json_decode(DB::table('jobs')->sole()->payload, true);
        $this->assertIsString($payload['data']['command']);
        $this->assertStringNotContainsString('invitee@example.test', json_encode($payload));
        $this->assertStringNotContainsString('SendAccountInvitation":', $payload['data']['command']);
        $job = unserialize(decrypt($payload['data']['command']));
        $this->assertInstanceOf(SendAccountInvitation::class, $job);
        Mail::mailer('array');
        $job->handle();
        $messages = Mail::getSymfonyTransport()->messages();
        $this->assertCount(1, $messages);
        $this->assertStringContainsString('/activate#', $messages->first()->getOriginalMessage()->getTextBody());
    }

    public function test_guest_regular_disabled_suspended_and_stale_admin_cannot_invite(): void
    {
        $this->get('/admin/invitations')->assertForbidden();
        $this->post('/admin/invitations', ['email' => 'blocked@example.test'])->assertForbidden();
        foreach ([['is_admin' => false], ['is_admin' => true, 'state' => 'disabled'], ['is_admin' => true, 'state' => 'suspended']] as $attributes) {
            $this->actingAs(User::factory()->create($attributes));
            $this->get('/admin/invitations')->assertForbidden();
            $this->post('/admin/invitations', ['email' => 'blocked@example.test'])->assertForbidden();
        }
        $admin = User::factory()->administrator()->create();
        $this->signedIn($admin, true);
        DB::table('users')->where('id', $admin->id)->update(['is_admin' => false]);
        $this->post('/admin/invitations', ['email' => 'blocked@example.test'])->assertForbidden();
        $this->assertDatabaseCount('invitations', 0);
        $this->assertDatabaseCount('jobs', 0);
    }

    public function test_real_encrypted_queue_delivers_activation_to_only_the_intended_mailpit_inbox(): void
    {
        $email = 'invite-'.Uuid::uuid7().'@example.test';
        $admin = User::factory()->administrator()->create();
        app(AccountInvitations::class)->invite($admin, $email, $this->contextFor($admin));
        config(['mail.default' => 'smtp']);
        $job = Queue::connection('database')->pop();
        $this->assertNotNull($job);
        $job->fire();
        $job->delete();
        $response = Http::timeout(5)->get('http://core-mail:8025/api/v1/search', ['query' => 'to:'.$email])->throw()->json();
        $this->assertSame(1, $response['messages_count']);
        $message = Http::timeout(5)->get('http://core-mail:8025/api/v1/message/'.$response['messages'][0]['ID'])->throw()->json();
        $this->assertSame($email, $message['To'][0]['Address']);
        $this->assertSame('Activate your Resumefolio account', $message['Subject']);
        $this->assertSame(1, preg_match('~/activate#([a-f0-9]{64})~', $message['Text'], $matches));
        $this->assertSame(hash('sha256', $matches[1], true), DB::table('invitations')->sole()->token_hash);
    }

    public function test_queued_invitation_does_not_send_after_account_disable(): void
    {
        $admin = User::factory()->administrator()->create();

        app(AccountInvitations::class)->invite(
            $admin,
            'revoked-invitation@example.test',
            $this->contextFor($admin)
        );

        $payload = json_decode(DB::table('jobs')->sole()->payload, true);
        $job = unserialize(decrypt($payload['data']['command']));

        $this->assertInstanceOf(SendAccountInvitation::class, $job);

        $target = User::query()
            ->where('email_normalized', 'revoked-invitation@example.test')
            ->sole();

        app(AccountAdministration::class)->change(
            $admin,
            $target->getAuthIdentifier(),
            'state',
            'disabled',
            (int) $target->version,
            $this->contextFor($admin)
        );

        Mail::mailer('array');
        $job->handle();

        $this->assertCount(0, Mail::getSymfonyTransport()->messages());
        $this->assertSame('disabled', $target->fresh()->state);
    }

    public function test_duplicate_email_and_authority_fields_are_rejected(): void
    {
        $this->signedIn(User::factory()->administrator()->create(), true);
        $this->post('/admin/invitations', ['email' => 'taken@example.test'])->assertSessionHasNoErrors();
        $this->post('/admin/invitations', ['email' => 'TAKEN@example.test'])->assertSessionHasErrors('email');
        foreach (['is_admin' => true, 'state' => 'active', 'projectforge_entitlement' => true, 'user_id' => 'chosen'] as $field => $value) {
            $this->post('/admin/invitations', ['email' => 'other@example.test', $field => $value])->assertSessionHasErrors($field);
        }
        $this->assertDatabaseCount('invitations', 1);
        $this->assertDatabaseCount('jobs', 1);
    }

    public function test_activation_consumes_once_and_cannot_change_recipient_or_grant_privilege(): void
    {
        [$token, $userId] = $this->invitation();
        $this->get('/activate')->assertOk()->assertHeader('Referrer-Policy', 'no-referrer')->assertHeader('Cache-Control', 'no-store, private')->assertInertia(fn (Assert $page) => $page->component('ActivateAccount')->missing('token'));
        $this->assertNull(DB::table('invitations')->sole()->consumed_at);
        $data = ['token' => $token, 'password' => self::PASSWORD, 'password_confirmation' => self::PASSWORD];
        foreach (['email' => 'other@example.test', 'user_id' => 'other', 'is_admin' => true, 'projectforge_entitlement' => true] as $field => $value) {
            $this->post('/activate', [...$data, $field => $value])->assertSessionHasErrors($field);
        }
        $this->post('/activate', $data)->assertRedirect('/login')->assertSessionHasNoErrors();
        $this->assertGuest();
        $user = DB::table('users')->where('id', $userId)->first();
        $this->assertSame('active', $user->state);
        $this->assertTrue(Hash::check(self::PASSWORD, $user->password_hash));
        $this->assertStringStartsWith('$argon2id$v=19$m=65536,t=3,p=1$', $user->password_hash);
        $this->assertSame(0, $user->is_admin);
        $this->assertSame(0, $user->projectforge_entitlement);
        $this->assertSame(2, $user->version);
        $this->assertDatabaseHas('audit_events', ['event_type' => 'account.activated', 'resource_id' => $userId]);
        $this->post('/activate', $data)->assertSessionHasErrors('token');
        $this->assertSame($user->password_hash, DB::table('users')->where('id', $userId)->value('password_hash'));
    }

    public function test_expired_boundary_forged_and_disabled_invitations_are_denied_without_mutation(): void
    {
        $this->freezeTime();
        [$token, $userId] = $this->invitation();
        foreach ([str_repeat('f', 64), 'invalid'] as $forged) {
            $this->post('/activate', ['token' => $forged, 'password' => self::PASSWORD, 'password_confirmation' => self::PASSWORD])->assertSessionHasErrors('token');
        }
        foreach (['disabled', 'suspended'] as $state) {
            DB::table('users')->where('id', $userId)->update(['state' => $state]);
            $this->post('/activate', ['token' => $token, 'password' => self::PASSWORD, 'password_confirmation' => self::PASSWORD])->assertSessionHasErrors('token');
        }
        DB::table('users')->where('id', $userId)->update(['state' => 'invited']);
        $this->travel(72)->hours();
        $this->post('/activate', ['token' => $token, 'password' => self::PASSWORD, 'password_confirmation' => self::PASSWORD])->assertSessionHasErrors('token');
        $this->travel(1)->second();
        $this->post('/activate', ['token' => $token, 'password' => self::PASSWORD, 'password_confirmation' => self::PASSWORD])->assertSessionHasErrors('token');
        $this->assertNull(DB::table('invitations')->sole()->consumed_at);
        $this->assertNull(DB::table('users')->where('id', $userId)->value('password_hash'));
        $this->assertSame('invited', DB::table('users')->where('id', $userId)->value('state'));
    }

    public function test_bad_passwords_never_consume_or_flash_credentials(): void
    {
        [$token] = $this->invitation();
        foreach (['short', str_repeat('a', 129), 'passwordpassword'] as $password) {
            $this->post('/activate', ['token' => $token, 'password' => $password, 'password_confirmation' => $password])->assertSessionHasErrors('password');
            $this->assertNull(session()->getOldInput('token'));
            $this->assertNull(session()->getOldInput('password'));
        }
        $this->post('/activate', ['token' => $token, 'password' => self::PASSWORD, 'password_confirmation' => 'mismatched'])->assertSessionHasErrors('password');
        $this->assertNull(DB::table('invitations')->sole()->consumed_at);
    }

    public function test_public_signup_is_absent_and_session_provider_round_trips_uuid(): void
    {
        $this->get('/register')->assertNotFound();
        $this->post('/register', ['email' => 'first@example.test', 'password' => self::PASSWORD])->assertNotFound();
        $this->get('/signup')->assertNotFound();
        $this->post('/signup')->assertNotFound();
        $user = User::factory()->create();
        $provider = Auth::createUserProvider('users');
        $this->assertSame($user->id, $provider->retrieveById($user->getAuthIdentifier())->getKey());
        $this->assertNull($provider->retrieveById('invalid'));
        $this->assertDatabaseCount('invitations', 0);
    }

    public function test_activation_is_rate_limited(): void
    {
        for ($attempt = 0; $attempt < 10; $attempt++) {
            $this->withServerVariables(['REMOTE_ADDR' => '192.0.2.77'])->post('/activate')->assertRedirect();
        }
        $this->post('/activate')->assertTooManyRequests();
    }

    public function test_unavailable_queue_rolls_back_the_entire_invitation(): void
    {
        $admin = User::factory()->administrator()->create();
        Queue::shouldReceive('connection')->once()->with('database')->andThrow(new \RuntimeException('Synthetic unavailable queue'));
        try {
            app(AccountInvitations::class)->invite($admin, 'rollback@example.test', $this->contextFor($admin));
            $this->fail('Queue failure must not report success.');
        } catch (\RuntimeException $exception) {
            $this->assertSame('Synthetic unavailable queue', $exception->getMessage());
        }
        $this->assertDatabaseMissing('users', ['email_normalized' => 'rollback@example.test']);
        $this->assertDatabaseCount('invitations', 0);
        $this->assertDatabaseCount('audit_events', 0);
    }

    private function invitation(): array
    {
        $admin = User::factory()->administrator()->create();
        app(AccountInvitations::class)->invite($admin, 'recipient@example.test', $this->contextFor($admin));
        $payload = json_decode(DB::table('jobs')->sole()->payload, true);
        $job = unserialize(decrypt($payload['data']['command']));
        $reflection = new \ReflectionProperty($job, 'token');

        return [$reflection->getValue($job), DB::table('invitations')->sole()->user_id];
    }
}
