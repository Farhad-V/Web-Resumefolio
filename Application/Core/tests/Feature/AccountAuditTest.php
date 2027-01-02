<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\AccountAudit;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;
use Ramsey\Uuid\Uuid;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\Concerns\AuthenticatesAccounts;
use Tests\TestCase;

class AccountAuditTest extends TestCase
{
    use AuthenticatesAccounts, DatabaseTransactions;

    private function event(User $actor, User $target, string $event, array $metadata, string $time, string $outcome = 'accepted'): string
    {
        $id = Uuid::uuid7();
        DB::table('audit_events')->insert([
            'id' => $id->getBytes(), 'actor_id' => $actor->id, 'resource_id' => $target->id,
            'event_type' => $event, 'outcome' => $outcome,
            'metadata_json' => json_encode($metadata, JSON_THROW_ON_ERROR), 'occurred_at' => $time,
        ]);

        return (string) $id;
    }

    public function test_audit_history_requires_current_administrator_factor_and_recent_authentication(): void
    {
        $path = '/admin/account-audit';
        $this->get($path)->assertRedirect('/login');
        $this->getJson($path)->assertUnauthorized();
        $this->signedIn(User::factory()->create())->getJson($path)->assertForbidden();
        $admin = User::factory()->administrator()->create();
        $context = $this->contextFor($admin);
        $this->signedIn($admin)->get($path)->assertRedirect('/login');
        $this->signedIn($admin, true)->withSession(['auth.password_confirmed_at' => now()->timestamp - 900])->getJson($path)->assertStatus(423);
        $this->signedIn($admin, true)->get($path)->assertOk();
        DB::table('users')->where('id', $admin->id)->increment('session_generation');

        try {
            app(AccountAudit::class)->history($admin, $context, 1);
            $this->fail('A revoked session must not read audit history.');
        } catch (HttpException $exception) {
            $this->assertSame(403, $exception->getStatusCode());
        }
        $this->get($path)->assertRedirect('/login');
    }

    public function test_history_is_paged_recent_read_only_and_exposes_only_selected_metadata(): void
    {
        $admin = User::factory()->administrator()->create();
        $target = User::factory()->create();
        $this->freezeTime();
        $now = now('UTC');
        $ids = [];
        for ($i = 0; $i < 25; $i++) {
            $ids[] = $this->event($admin, $target, 'account.administrator_changed', [
                'old_is_admin' => false, 'new_is_admin' => true, 'version' => 2,
                'password' => 'AUDIT-PRIVATE-CANARY', 'secret' => ['private body'],
            ], $now->format('Y-m-d H:i:s.u'));
        }
        $boundary = $this->event($admin, $target, 'account.state_changed', ['old_state' => 'active', 'new_state' => 'disabled'], $now->copy()->subDays(180)->format('Y-m-d H:i:s.u'));
        $old = $this->event($admin, $target, 'account.state_changed', ['old_state' => 'active'], $now->copy()->subDays(180)->subSecond()->format('Y-m-d H:i:s.u'));
        $this->event($target, $target, 'profile.updated', ['content' => 'UNRELATED-PRIVATE-CANARY'], $now->format('Y-m-d H:i:s.u'));
        rsort($ids, SORT_STRING);

        $this->signedIn($admin, true);
        $response = $this->get('/admin/account-audit');
        $response->assertOk()->assertHeader('Cache-Control', 'no-store, private')
            ->assertInertia(fn (Assert $page) => $page->component('AccountAudit')->has('events', 25)
                ->where('page', 1)->where('hasMore', true)->where('events.0.id', $ids[0])
                ->where('events.24.id', $ids[24])->where('events.0.actorId', $admin->getAuthIdentifier())
                ->where('events.0.targetId', $target->getAuthIdentifier())
                ->where('events.0.details', ['old_is_admin' => false, 'new_is_admin' => true, 'version' => 2]));
        $response->assertDontSee('AUDIT-PRIVATE-CANARY')->assertDontSee('UNRELATED-PRIVATE-CANARY')
            ->assertDontSee($target->email_normalized);
        $this->get('/admin/account-audit?page=2')->assertInertia(fn (Assert $page) => $page->has('events', 1)
            ->where('events.0.id', $boundary)->where('page', 2)->where('hasMore', false));
        $this->getJson('/admin/account-audit?page=10001')->assertUnprocessable();
        $this->getJson('/admin/account-audit?actorId='.$target->getAuthIdentifier())->assertUnprocessable();
        $this->postJson('/admin/account-audit', ['id' => $old])->assertStatus(405);
        $this->assertDatabaseCount('audit_events', 28);
        $this->assertDatabaseHas('audit_events', ['id' => Uuid::fromString($old)->getBytes()]);
    }

    public function test_rejected_authenticated_account_changes_record_only_safe_reason_and_preserve_single_effect(): void
    {
        $admin = User::factory()->administrator()->create();
        $target = User::factory()->create();
        $path = '/admin/accounts/'.$target->getAuthIdentifier();
        $this->signedIn($admin, true)->postJson($path.'/state', ['expectedVersion' => 1, 'state' => 'suspended'])->assertRedirect('/admin/accounts');
        $this->postJson($path.'/state', ['expectedVersion' => 1, 'state' => 'disabled'])->assertConflict();
        $this->postJson($path.'/state', ['expectedVersion' => 2, 'state' => 'disabled', 'token' => 'DENIED-SECRET-CANARY'])->assertUnprocessable();

        $this->assertSame('suspended', $target->fresh()->state);
        $this->assertSame(2, $target->fresh()->version);
        $this->assertSame(1, DB::table('audit_events')->where('event_type', 'account.state_changed')->where('outcome', 'accepted')->count());
        $denied = DB::table('audit_events')->where('event_type', 'account.administration_rejected')->where('outcome', 'denied')->get();
        $this->assertCount(2, $denied);
        $reasons = [];
        foreach ($denied as $row) {
            $this->assertSame($admin->id, $row->actor_id);
            $this->assertSame($target->id, $row->resource_id);
            $this->assertStringNotContainsString('DENIED-SECRET-CANARY', $row->metadata_json);
            $data = json_decode($row->metadata_json, true);
            $this->assertSame('state', $data['operation']);
            $this->assertCount(2, $data);
            $reasons[] = $data['status'];
        }
        sort($reasons);
        $this->assertSame([409, 422], $reasons);
        $missing = (string) Uuid::uuid7();
        $this->postJson('/admin/accounts/'.$missing.'/state', ['expectedVersion' => 1, 'state' => 'disabled'])->assertNotFound();
        $this->assertDatabaseHas('audit_events', ['actor_id' => $admin->id, 'resource_id' => null, 'event_type' => 'account.administration_rejected', 'outcome' => 'denied']);
        $this->get('/admin/account-audit')->assertInertia(fn (Assert $page) => $page->has('events', 4));
    }

    public function test_account_administration_attempts_are_rate_limited_before_recording_or_mutation(): void
    {
        $this->freezeTime();
        $admin = User::factory()->administrator()->create();
        $target = User::factory()->create();
        $path = '/admin/accounts/'.$target->getAuthIdentifier().'/state';
        $this->signedIn($admin, true);

        for ($i = 0; $i < 20; $i++) {
            $this->postJson($path, ['expectedVersion' => 1, 'state' => 'invalid'])->assertUnprocessable();
        }
        $this->postJson($path, ['expectedVersion' => 1, 'state' => 'disabled'])->assertTooManyRequests();

        $this->assertSame('active', $target->fresh()->state);
        $this->assertSame(1, (int) $target->fresh()->version);
        $this->assertSame(20, DB::table('audit_events')->where('event_type', 'account.administration_rejected')->where('actor_id', $admin->id)->where('outcome', 'denied')->count());
        $this->assertSame(0, DB::table('audit_events')->where('event_type', 'account.state_changed')->where('actor_id', $admin->id)->count());
    }
}
