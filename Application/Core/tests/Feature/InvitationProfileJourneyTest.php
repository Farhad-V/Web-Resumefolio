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
use Inertia\Testing\AssertableInertia as Assert;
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
    }

    private function reloadSession(): void
    {
        $store = app('session')->driver();
        $id = $store->getId();
        $store->save();
        $store->flush();
        $store->start();
        Auth::forgetGuards();
        $this->withCookie(config('session.cookie'), $id);
    }
}
