<?php

namespace Tests\Feature;

use App\Models\Profile;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;
use PragmaRX\Google2FA\Google2FA;
use Ramsey\Uuid\Uuid;
use Tests\TestCase;

class InvitationProfileJourneyTest extends TestCase
{
    use DatabaseTransactions;

    public function test_delivered_invitation_activates_once_then_signs_in_to_a_persisted_private_profile(): void
    {
        $this->assertSame('resumefolio_core_test', DB::selectOne('SELECT DATABASE() AS name')->name);
        $admin = User::factory()->administrator()->create();
        $email = 'journey-'.Uuid::uuid7().'@example.test';
        $password = 'A unique synthetic journey passphrase 2026';

        $this->post('/login', ['email' => $admin->email_normalized, 'password' => 'A synthetic passphrase for tests'])->assertRedirect('/two-factor-challenge');
        $this->reloadSession();
        $this->post('/two-factor-challenge', ['recovery_code' => 'synthetic-one-use-recovery-code'])->assertRedirect('/workspace');
        $this->from('/admin/invitations')->post('/admin/invitations', ['email' => $email])->assertRedirect('/admin/invitations')->assertSessionHasNoErrors();
        $recipient = User::query()->where('email_normalized', $email)->sole();
        $this->assertSame('invited', $recipient->state);
        $this->assertNull($recipient->password_hash);

        config(['mail.default' => 'smtp']);
        $job = Queue::connection('database')->pop();
        $this->assertNotNull($job);
        $job->fire();
        $job->delete();
        $inbox = Http::timeout(5)->get('http://core-mail:8025/api/v1/search', ['query' => 'to:'.$email])->throw()->json();
        $this->assertSame(1, $inbox['messages_count']);
        $message = Http::timeout(5)->get('http://core-mail:8025/api/v1/message/'.$inbox['messages'][0]['ID'])->throw()->json();
        $this->assertCount(1, $message['To']);
        $this->assertSame($email, $message['To'][0]['Address']);
        $this->assertSame('Activate your Resumefolio account', $message['Subject']);
        $this->assertSame(1, preg_match('~/activate#([a-f0-9]{64})~', $message['Text'], $matches));
        $token = $matches[1];
        $this->assertSame(hash('sha256', $token, true), DB::table('invitations')->where('user_id', $recipient->id)->value('token_hash'));

        $this->post('/logout')->assertRedirect('/');
        $this->reloadSession();
        $this->get('/profile')->assertRedirect('/login');
        $this->get('/activate')->assertOk()->assertInertia(fn (Assert $page) => $page->component('ActivateAccount')->missing('token'));
        $activation = ['token' => $token, 'password' => $password, 'password_confirmation' => $password];
        $this->post('/activate', $activation)->assertRedirect('/login')->assertSessionHasNoErrors();
        $this->assertGuest();
        $recipient->refresh();
        $this->assertSame('active', $recipient->state);
        $this->assertFalse($recipient->is_admin);
        $this->assertFalse($recipient->projectforge_entitlement);
        $this->assertTrue(Hash::check($password, $recipient->password_hash));
        $this->assertNotNull(DB::table('invitations')->where('user_id', $recipient->id)->value('consumed_at'));
        $hash = $recipient->password_hash;
        $this->post('/activate', [...$activation, 'password' => 'A different synthetic passphrase 2026', 'password_confirmation' => 'A different synthetic passphrase 2026'])->assertSessionHasErrors('token');
        $this->assertSame($hash, $recipient->fresh()->password_hash);

        $this->post('/login', ['email' => $email, 'password' => $password])->assertRedirect('/workspace')->assertSessionHasNoErrors();
        $this->reloadSession();
        $this->get('/workspace')->assertOk();
        $this->assertAuthenticatedAs($recipient);
        $profile = Profile::query()->where('owner_id', $recipient->id)->sole();
        $id = (string) Uuid::fromBytes($profile->id);
        $this->get('/profile')->assertInertia(fn (Assert $page) => $page->component('PrivateProfile')->where('profile.id', $id)->where('profile.version', 1)->has('profile.entries', 0));
        $entries = [['id' => (string) Uuid::uuid7(), 'text' => 'Synthetic journey: saved a private professional achievement.']];
        $this->patch('/profiles/'.$id, ['expectedVersion' => 1, 'entries' => $entries])->assertRedirect('/profiles/'.$id)->assertSessionHasNoErrors();
        $this->reloadSession();
        $this->get('/profiles/'.$id)->assertInertia(fn (Assert $page) => $page->component('PrivateProfile')->where('profile.version', 2)->where('profile.entries', $entries));
        $this->assertSame(['entries' => $entries], $profile->fresh()->content_json);
        $this->assertDatabaseHas('audit_events', ['event_type' => 'profile.updated', 'actor_id' => $recipient->id, 'resource_id' => $profile->id]);

        $oldId = session()->getId();
        $oldSession = (array) DB::table('sessions')->where('id', $oldId)->sole();
        $this->assertSame($recipient->getAuthIdentifier(), $oldSession['user_id'], 'The captured session must belong to the invited recipient.');
        $other = User::factory()->create();
        $otherProfile = Profile::query()->where('owner_id', $other->id)->sole();
        $otherId = (string) Uuid::fromBytes($otherProfile->id);
        $this->get('/accounts/'.$other->getAuthIdentifier())->assertNotFound();
        $this->get('/profiles/'.$otherId)->assertNotFound();
        $this->patchJson('/profiles/'.$otherId, ['expectedVersion' => 1, 'entries' => $entries])->assertNotFound();
        $this->patchJson('/profiles/'.$id, ['expectedVersion' => 2, 'entries' => [], 'owner_id' => $other->getAuthIdentifier()])->assertUnprocessable();
        $this->assertSame(1, $otherProfile->fresh()->version);
        $this->assertSame($recipient->id, $profile->fresh()->owner_id);

        // Recovery consumes a link actually received over SMTP, not a minted test token.
        $this->from('/forgot-password')->post('/forgot-password', ['email' => $email])->assertSessionHasNoErrors();
        $job = Queue::connection('database')->pop();
        $this->assertNotNull($job);
        $job->fire();
        $job->delete();
        $inbox = Http::timeout(5)->get('http://core-mail:8025/api/v1/search', ['query' => 'to:'.$email])->throw()->json();
        $this->assertSame(2, $inbox['messages_count']);
        $resetMessages = array_values(array_filter($inbox['messages'], fn ($message) => $message['Subject'] === 'Reset your Resumefolio password'));
        $this->assertCount(1, $resetMessages);
        $message = Http::timeout(5)->get('http://core-mail:8025/api/v1/message/'.$resetMessages[0]['ID'])->throw()->json();
        $this->assertSame($email, $message['To'][0]['Address']);
        $this->assertSame(1, preg_match('~/reset-password#([^\s]+)~', $message['Text'], $matches));
        parse_str($matches[1], $recovery);
        $this->assertSame($email, $recovery['email']);
        $newPassword = 'A changed synthetic journey passphrase 2026';
        $reset = [...$recovery, 'password' => $newPassword, 'password_confirmation' => $newPassword];
        // A separate guest browser recovers while the original owner session is still live.
        $this->resumeSession(Str::random(40));
        $this->assertGuest();
        $this->assertDatabaseHas('sessions', ['id' => $oldId]);
        $this->post('/reset-password', $reset)->assertRedirect('/login')->assertSessionHasNoErrors();
        $this->assertGuest();
        $this->assertDatabaseMissing('sessions', ['id' => $oldId]);
        $this->assertSame(2, $recipient->fresh()->session_generation);
        $this->post('/reset-password', $reset)->assertSessionHasErrors('token');
        $this->post('/login', ['email' => $email, 'password' => $password])->assertSessionHasErrors('email');

        // A stale native row cannot restore authority after password recovery.
        DB::table('sessions')->updateOrInsert(['id' => $oldId], $oldSession);
        $this->resumeSession($oldId);
        $this->get('/profiles/'.$id)->assertRedirect('/login');
        $this->assertGuest();
        $this->post('/login', ['email' => $email, 'password' => $newPassword])->assertRedirect('/workspace');
        $this->reloadSession();
        $this->get('/profiles/'.$id)->assertInertia(fn (Assert $page) => $page->where('profile.entries', $entries));

        $revokedId = session()->getId();
        $revokedSession = (array) DB::table('sessions')->where('id', $revokedId)->sole();
        $this->delete('/account/sessions')->assertRedirect('/login');
        DB::table('sessions')->updateOrInsert(['id' => $revokedId], $revokedSession);
        $this->resumeSession($revokedId);
        $this->get('/profiles/'.$id)->assertRedirect('/login');
        $this->assertGuest();
        $this->assertSame(['entries' => $entries], $profile->fresh()->content_json);
        $this->get('/register')->assertNotFound();
        $this->post('/register', ['email' => 'uninvited@example.test', 'password' => $newPassword])->assertNotFound();
    }

    public function test_real_totp_admits_admin_operations_without_private_content_access(): void
    {
        $admin = User::factory()->administrator()->create();
        $owner = User::factory()->create();
        $profile = Profile::query()->where('owner_id', $owner->id)->sole();
        $id = (string) Uuid::fromBytes($profile->id);
        $this->post('/login', ['email' => $admin->email_normalized, 'password' => 'A synthetic passphrase for tests'])->assertRedirect('/two-factor-challenge');
        $this->reloadSession();
        $this->assertGuest();
        $this->get('/admin/accounts')->assertForbidden();
        $code = (new Google2FA)->getCurrentOtp(decrypt($admin->two_factor_secret));
        $invalid = str_pad((string) (((int) $code + 1) % 1000000), 6, '0', STR_PAD_LEFT);
        $this->post('/two-factor-challenge', ['code' => $invalid])->assertSessionHasErrors('code');
        $this->assertGuest();
        $this->post('/two-factor-challenge', ['code' => $code])->assertRedirect('/workspace');
        $this->reloadSession();
        $this->get('/admin/accounts')->assertOk();
        $this->get('/admin/invitations')->assertOk();
        $this->get('/profiles/'.$id)->assertNotFound();
        $this->patchJson('/profiles/'.$id, ['expectedVersion' => 1, 'entries' => []])->assertNotFound();
        $this->get('/accounts/'.$owner->getAuthIdentifier())->assertNotFound();
        $this->post('/admin/accounts/'.$owner->getAuthIdentifier().'/revoke_sessions', ['expectedVersion' => 1])->assertRedirect('/admin/accounts');
        $this->assertSame(2, $owner->fresh()->session_generation);
        $this->assertFalse($owner->fresh()->projectforge_entitlement);
        $this->assertSame(1, $profile->fresh()->version);
        $this->delete('/user/two-factor-authentication')->assertForbidden();
    }

    private function resumeSession(string $id): void
    {
        $store = app('session')->driver();
        $store->flush();
        $store->setId($id);
        $store->start();
        Auth::forgetGuards();
        app()->forgetInstance('auth.driver');
        $this->withCookie(config('session.cookie'), $id);
    }

    private function reloadSession(): void
    {
        $store = app('session')->driver();
        $id = $store->getId();
        $store->save();
        $store->flush();
        $store->start();
        Auth::forgetGuards();
        // A real HTTP worker resolves this singleton afresh for session user_id metadata.
        app()->forgetInstance('auth.driver');
        $this->withCookie(config('session.cookie'), $id);
    }
}
