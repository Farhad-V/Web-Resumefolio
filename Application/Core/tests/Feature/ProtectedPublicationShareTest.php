<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\PublicationShares;
use App\Services\PublishesResumes;
use App\Services\ResumeDrafts;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Ramsey\Uuid\Uuid;
use Tests\Concerns\AuthenticatesAccounts;
use Tests\Concerns\CreatesRecoveryPublication;
use Tests\TestCase;

class ProtectedPublicationShareTest extends TestCase
{
    use AuthenticatesAccounts, CreatesRecoveryPublication, DatabaseTransactions;

    private function createShare(array $f): array
    {
        return $this->postJson($f['path'].'/shares', ['operationId' => (string) Uuid::uuid7(), 'password' => 'Synthetic sharing passphrase!', 'password_confirmation' => 'Synthetic sharing passphrase!'])->assertCreated()->json('share');
    }

    private function viewer(): void
    {
        Auth::forgetGuards();
        $this->flushSession();
    }

    private function access(array $share, string $password = 'Synthetic sharing passphrase!')
    {
        return $this->postJson('/shared/access', ['shareToken' => parse_url($share['url'], PHP_URL_FRAGMENT), 'password' => $password]);
    }

    public function test_owner_can_share_exact_publication_text_with_a_fresh_password_viewer(): void
    {
        $f = $this->recoveryPublication();
        $share = $this->postJson($f['path'].'/shares', ['operationId' => (string) Uuid::uuid7(), 'password' => 'Synthetic sharing passphrase!', 'password_confirmation' => 'Synthetic sharing passphrase!'])->assertCreated()->json('share');
        $token = parse_url($share['url'], PHP_URL_FRAGMENT);
        $this->assertMatchesRegularExpression('/\A[a-f0-9]{64}\z/', $token);
        Auth::forgetGuards();
        $this->flushSession();
        $this->getJson('/shared/view')->assertForbidden();
        $this->postJson('/shared/access', ['shareToken' => $token, 'password' => 'Synthetic sharing passphrase!'])->assertOk();
        $this->getJson('/shared/view')->assertOk()->assertJsonPath('content.displayName', 'Synthetic Recovery Person')->assertJsonMissingPath('content.files')->assertJsonMissingPath('content.resumeId');
        $this->assertGuest();
        $this->getJson($f['path'])->assertUnauthorized();
    }

    public function test_create_replay_and_secret_storage_do_not_publish_or_reveal_private_fields(): void
    {
        $f = $this->recoveryPublication();
        $data = ['operationId' => (string) Uuid::uuid7(), 'password' => 'Synthetic sharing passphrase!', 'password_confirmation' => 'Synthetic sharing passphrase!'];
        $share = $this->postJson($f['path'].'/shares', $data)->assertCreated()->json('share');
        $this->postJson($f['path'].'/shares', $data)->assertOk()->assertJsonPath('share.url', $share['url']);
        $this->postJson($f['path'].'/shares', [...$data, 'password' => 'Different sharing passphrase!', 'password_confirmation' => 'Different sharing passphrase!'])->assertConflict();
        $row = DB::table('publication_shares')->where('owner_id', $f['owner']->id)->sole();
        $token = parse_url($share['url'], PHP_URL_FRAGMENT);
        $this->assertSame(hash('sha256', $token, true), $row->token_hash);
        $this->assertNotSame($token, $row->token_encrypted);
        $this->assertTrue(Hash::check($data['password'], $row->password_hash));
        $this->assertSame(1, DB::table('publication_revisions')->where('owner_id', $f['owner']->id)->count());
        $audit = DB::table('audit_events')->where('actor_id', $f['owner']->id)->where('event_type', 'resume.share_created')->sole();
        $this->assertStringNotContainsString($token, $audit->metadata_json);
        $this->assertStringNotContainsString($data['password'], $audit->metadata_json);
        $this->getJson($f['path'].'/sharing')->assertOk()->assertJsonMissingPath('sharing.shares.0.password_hash');
        $this->viewer();
        $this->get('/shared')->assertOk()->assertDontSee('Synthetic Recovery Person')->assertHeader('Referrer-Policy', 'no-referrer')->assertHeader('Cache-Control', 'no-store, private');
        $this->access($share)->assertOk();
        $this->getJson('/shared/view')->assertOk()->assertHeader('Cache-Control', 'no-store, private')->assertHeader('Referrer-Policy', 'no-referrer')->assertJsonMissingPath('content.files')->assertJsonMissingPath('content.youtube');
        $this->getJson('/shared/media/'.Uuid::uuid7())->assertNotFound();
    }

    public function test_password_change_and_disable_revoke_existing_viewers_and_reject_stale_owner_commands(): void
    {
        $f = $this->recoveryPublication();
        $share = $this->createShare($f);
        $this->viewer();
        $this->access($share)->assertOk();
        $proof = session('viewer');
        $this->signedIn($f['owner'])->patchJson($f['path'].'/shares/'.$share['id'], ['action' => 'password', 'expectedGeneration' => 1, 'password' => 'Changed sharing passphrase!', 'password_confirmation' => 'Changed sharing passphrase!'])->assertOk()->assertJsonPath('share.generation', 2);
        $this->patchJson($f['path'].'/shares/'.$share['id'], ['action' => 'disable', 'expectedGeneration' => 1])->assertConflict();
        $this->viewer();
        $this->withSession(['viewer' => $proof])->getJson('/shared/view')->assertForbidden();
        $this->access($share)->assertUnprocessable();
        $this->access($share, 'Changed sharing passphrase!')->assertOk();
        $proof = session('viewer');
        $this->signedIn($f['owner'])->patchJson($f['path'].'/shares/'.$share['id'], ['action' => 'disable', 'expectedGeneration' => 2])->assertOk()->assertJsonPath('share.state', 'disabled')->assertJsonPath('share.generation', 3);
        $this->viewer();
        $this->withSession(['viewer' => $proof])->getJson('/shared/view')->assertForbidden();
        $this->access($share, 'Changed sharing passphrase!')->assertUnprocessable();
        $this->assertSame(1, DB::table('publication_revisions')->where('owner_id', $f['owner']->id)->count());
    }

    public function test_owner_scope_input_validation_and_current_session_are_required(): void
    {
        $f = $this->recoveryPublication();
        $share = $this->createShare($f);
        foreach ([User::factory()->create(), User::factory()->administrator()->create()] as $other) {
            $this->signedIn($other, $other->is_admin)->getJson($f['path'].'/sharing')->assertNotFound();
            $this->patchJson($f['path'].'/shares/'.$share['id'], ['action' => 'disable', 'expectedGeneration' => 1])->assertNotFound();
        }
        $this->signedIn($f['owner']);
        $this->postJson($f['path'].'/shares', ['operationId' => (string) Uuid::uuid7(), 'password' => 'short', 'password_confirmation' => 'short'])->assertUnprocessable();
        $this->patchJson($f['path'].'/shares/'.$share['id'], ['action' => 'disable', 'expectedGeneration' => 1, 'owner_id' => 'changed'])->assertUnprocessable();
        $this->patchJson($f['path'].'/shares/'.Uuid::uuid7(), ['action' => 'disable', 'expectedGeneration' => 1])->assertNotFound();
        DB::table('users')->where('id', $f['owner']->id)->update(['session_generation' => 2]);
        $this->get($f['path'].'/sharing')->assertRedirect('/login');
        $this->assertSame('active', DB::table('publication_shares')->where('owner_id', $f['owner']->id)->value('state'));
    }

    public function test_idle_absolute_expiry_suspension_and_archival_deny_every_subsequent_admission(): void
    {
        $f = $this->recoveryPublication();
        $share = $this->createShare($f);
        $this->viewer();
        $this->access($share)->assertOk();
        $this->travel(1800)->seconds();
        $this->getJson('/shared/view')->assertForbidden();
        $this->access($share)->assertOk();
        $proof = session('viewer');
        $proof['startedAt'] = now()->timestamp - 28800;
        $this->withSession(['viewer' => $proof])->getJson('/shared/view')->assertForbidden();
        $this->access($share)->assertOk();
        DB::table('users')->where('id', $f['owner']->id)->update(['state' => 'suspended']);
        $this->getJson('/shared/view')->assertForbidden();
        $this->access($share)->assertUnprocessable();
        DB::table('users')->where('id', $f['owner']->id)->update(['state' => 'active']);
        $this->access($share)->assertOk();
        DB::table('resumes')->where('owner_id', $f['owner']->id)->update(['archived_at' => now()]);
        $this->getJson('/shared/view')->assertForbidden();
    }

    public function test_share_stays_on_exact_publication_and_cannot_access_another_share_or_private_files(): void
    {
        $f = $this->recoveryPublication();
        $share = $this->createShare($f);
        app(ResumeDrafts::class)->save($f['owner'], $f['resume'], 'en', 2, [['id' => (string) Uuid::uuid7(), 'text' => 'Unshared later content.']], $this->contextFor($f['owner']));
        $review = app(PublishesResumes::class)->review($f['owner'], $this->contextFor($f['owner']), $f['resume'], 'en');
        app(PublishesResumes::class)->publish($f['owner'], $this->contextFor($f['owner']), $f['resume'], 'en', ['operationId' => (string) Uuid::uuid7(), 'reviewToken' => $review['reviewToken'], 'confirmed' => true, 'displayName' => 'Later private name', 'contactMethod' => 'private@fixture.invalid']);
        $this->viewer();
        $this->access($share)->assertOk();
        $this->getJson('/shared/view')->assertOk()->assertJsonPath('content.revision', 1)->assertJsonPath('content.entries.0.text', 'Retain exact synthetic publication content.')->assertDontSee('Later private name');
        $this->postJson('/shared/access', ['shareToken' => str_repeat('0', 64), 'password' => 'Synthetic sharing passphrase!'])->assertUnprocessable();
        $this->getJson('/shared/view')->assertForbidden();
        $this->getJson('/media/'.Uuid::uuid7().'/content')->assertUnauthorized();
    }

    public function test_password_failure_limits_apply_per_link_ip_and_globally_without_flashing_secrets(): void
    {
        $f = $this->recoveryPublication();
        $share = $this->createShare($f);
        $this->viewer();
        $this->withServerVariables(['REMOTE_ADDR' => '192.0.2.151']);
        for ($i = 0; $i < 5; $i++) {
            $this->access($share, 'wrong password')->assertUnprocessable();
        }
        $this->access($share)->assertStatus(429)->assertHeader('Retry-After');
        $this->travel(901)->seconds();
        $this->access($share)->assertOk();
        $key = 'share.ip.'.hash('sha256', '192.0.2.151');
        for ($i = 0; $i < 30; $i++) {
            RateLimiter::hit($key, 900);
        }
        $this->access($share)->assertStatus(429);
        RateLimiter::clear($key);
        $this->post('/shared/access', ['shareToken' => parse_url($share['url'], PHP_URL_FRAGMENT), 'password' => 'wrong password'])->assertSessionMissing('_old_input.shareToken')->assertSessionMissing('_old_input.password');
    }

    public function test_audit_failure_rolls_back_share_and_same_command_can_retry(): void
    {
        $f = $this->recoveryPublication();
        $data = ['operationId' => (string) Uuid::uuid7(), 'password' => 'Synthetic sharing passphrase!'];
        $fail = true;
        DB::listen(function ($query) use (&$fail) {
            if ($fail && str_starts_with($query->sql, 'insert into `audit_events`') && in_array('resume.share_created', $query->bindings, true)) {
                $fail = false;
                throw new \RuntimeException('Synthetic share audit failure.');
            }
        });
        try {
            app(PublicationShares::class)->create($f['owner'], $this->contextFor($f['owner']), $f['resume'], $f['publication'], $data);
            $this->fail('Expected transactional audit failure.');
        } catch (\RuntimeException $exception) {
            $this->assertSame('Synthetic share audit failure.', $exception->getMessage());
        }
        $this->assertSame(0, DB::table('publication_shares')->where('owner_id', $f['owner']->id)->count());
        $this->assertTrue(app(PublicationShares::class)->create($f['owner'], $this->contextFor($f['owner']), $f['resume'], $f['publication'], $data)['created']);
    }

    public function test_normal_form_string_generation_can_disable_without_creating_another_share(): void
    {
        $f = $this->recoveryPublication();
        $share = $this->createShare($f);
        $this->patch($f['path'].'/shares/'.$share['id'], ['action' => 'disable', 'expectedGeneration' => '1'])->assertRedirect($f['path'].'/sharing')->assertSessionHas('status');
        $this->assertSame('disabled', DB::table('publication_shares')->where('owner_id', $f['owner']->id)->sole()->state);
    }
}
