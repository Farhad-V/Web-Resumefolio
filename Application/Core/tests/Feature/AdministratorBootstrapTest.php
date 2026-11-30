<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class AdministratorBootstrapTest extends TestCase
{
    use DatabaseTransactions;

    private function bootstrapOptions(): array
    {
        return ['email' => 'operator@example.test', '--environment' => 'testing', '--database' => 'resumefolio_core_test', '--review' => 'SYNTHETIC-REVIEW-10'];
    }

    public function test_reviewed_operator_bootstrap_creates_one_admin_without_forge_or_factor_bypass(): void
    {
        $password = 'A unique operator test passphrase';
        $this->artisan('core:bootstrap-admin', $this->bootstrapOptions())->expectsQuestion('Password', $password)->expectsQuestion('Confirm password', $password)->assertSuccessful();
        $user = User::query()->where('email_normalized', 'operator@example.test')->sole();
        $this->assertTrue($user->is_admin);
        $this->assertFalse($user->projectforge_entitlement);
        $this->assertFalse($user->hasEnabledTwoFactorAuthentication());
        $this->assertTrue(Hash::check($password, $user->password_hash));
        $event = DB::table('audit_events')->where('event_type', 'account.administrator_bootstrapped')->sole();
        $this->assertNull($event->actor_id);
        $this->assertSame('SYNTHETIC-REVIEW-10', json_decode($event->metadata_json, true)['review_reference']);
        $this->artisan('core:bootstrap-admin', [...$this->bootstrapOptions(), 'email' => 'second@example.test'])->assertFailed();
        $this->assertSame(1, User::query()->where('is_admin', true)->count());
        $this->post('/login', ['email' => $user->email_normalized, 'password' => $password])->assertRedirect('/security/two-factor');
        $this->get('/workspace')->assertRedirect('/security/two-factor');
    }

    public function test_missing_review_wrong_environment_or_wrong_database_never_bootstraps(): void
    {
        foreach ([['--review' => ''], ['--environment' => 'production'], ['--database' => 'projectforge_test']] as $override) {
            $this->artisan('core:bootstrap-admin', [...$this->bootstrapOptions(), ...$override])->assertFailed();
        }
        $this->assertDatabaseCount('users', 0);
        $this->assertNull(DB::table('identity_control')->where('id', 1)->value('bootstrap_completed_at'));
    }

    public function test_weak_or_mismatched_operator_passwords_do_not_create_an_administrator(): void
    {
        foreach ([['short', 'short'], ['A unique operator test passphrase', 'mismatch']] as [$password, $confirmation]) {
            $this->artisan('core:bootstrap-admin', $this->bootstrapOptions())->expectsQuestion('Password', $password)->expectsQuestion('Confirm password', $confirmation)->assertFailed();
        }
        $this->assertDatabaseCount('users', 0);
        $this->assertDatabaseCount('audit_events', 0);
    }
}
