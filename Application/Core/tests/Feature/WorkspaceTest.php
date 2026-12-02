<?php

namespace Tests\Feature;

use App\Models\Profile;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;
use Ramsey\Uuid\Uuid;
use Tests\Concerns\AuthenticatesAccounts;
use Tests\TestCase;

class WorkspaceTest extends TestCase
{
    use AuthenticatesAccounts, DatabaseTransactions;

    public function test_dashboard_and_sections_require_a_current_admitted_session(): void
    {
        foreach (['/workspace', '/workspace/resumes', '/workspace/media', '/workspace/applications', '/workspace/projectforge'] as $path) {
            $this->get($path)->assertRedirect('/login');
        }
        $user = User::factory()->create();
        $this->signedIn($user)->get('/workspace')->assertOk();
        DB::table('users')->where('id', $user->id)->increment('session_generation');
        $this->get('/workspace/media')->assertRedirect('/login');
    }

    public function test_dashboard_counts_only_owned_profile_entries_and_shares_no_professional_content(): void
    {
        $owner = User::factory()->create();
        $other = User::factory()->create();
        Profile::query()->where('owner_id', $other->id)->update(['content_json' => json_encode(['entries' => [['id' => (string) Uuid::uuid7(), 'text' => 'Private foreign content']]])]);
        $this->signedIn($owner)->get('/workspace?userId='.$other->getAuthIdentifier())->assertInertia(fn (Assert $page) => $page
            ->component('Workspace')->where('profileSummary.state', 'empty')->where('profileSummary.entryCount', 0)
            ->where('workspace.accountLabel', $owner->email_normalized)->where('workspace.canAdmin', false)
            ->where('workspace.forge.state', 'not_entitled')->where('workspace.forge.url', null)
            ->missing('user')->missing('profile')->missing('sessions'));
        Profile::query()->where('owner_id', $owner->id)->update(['content_json' => json_encode(['entries' => [['id' => (string) Uuid::uuid7(), 'text' => 'Owned professional content']]])]);
        $response = $this->get('/workspace');
        $response->assertInertia(fn (Assert $page) => $page->where('profileSummary.state', 'ready')->where('profileSummary.entryCount', 1));
        $response->assertDontSee('Owned professional content')->assertDontSee('Private foreign content')->assertDontSee($other->email_normalized);
    }

    public function test_missing_profile_is_unavailable_not_an_empty_or_foreign_profile(): void
    {
        $user = User::factory()->create();
        Profile::query()->where('owner_id', $user->id)->delete();
        $this->signedIn($user)->get('/workspace')->assertInertia(fn (Assert $page) => $page
            ->where('profileSummary.state', 'unavailable')->where('profileSummary.entryCount', null));
    }

    public function test_future_sections_report_unavailable_without_invented_records(): void
    {
        $user = User::factory()->create();
        foreach (['resumes', 'media', 'applications', 'projectforge'] as $section) {
            $this->signedIn($user)->get('/workspace/'.$section)->assertInertia(fn (Assert $page) => $page
                ->component('WorkspaceSection')->where('section', $section)->missing('items')->missing('repositories'));
        }
        $this->get('/workspace/unknown')->assertNotFound();
    }

    public function test_forge_origin_requires_current_entitlement_and_an_explicit_safe_origin(): void
    {
        config(['workspace.forge_url' => 'https://forge.example.test']);
        $user = User::factory()->create();
        $this->signedIn($user)->get('/workspace')->assertInertia(fn (Assert $page) => $page->where('workspace.forge.url', null));
        DB::table('users')->where('id', $user->id)->update(['projectforge_entitlement' => true]);
        $response = $this->get('/workspace');
        $response->assertInertia(fn (Assert $page) => $page
            ->where('workspace.forge.state', 'available')->where('workspace.forge.url', 'https://forge.example.test'));
        $version = $response->inertiaPage()['version'];
        DB::table('users')->where('id', $user->id)->update(['projectforge_entitlement' => false]);
        $this->withHeaders(['X-Inertia' => 'true', 'X-Inertia-Version' => $version, 'X-Inertia-Partial-Component' => 'Workspace', 'X-Inertia-Partial-Data' => 'profileSummary'])
            ->get('/workspace')->assertOk()->assertJsonPath('props.workspace.forge.state', 'not_entitled')->assertJsonPath('props.workspace.forge.url', null);
    }

    public function test_unsafe_or_unconfigured_forge_origin_is_unavailable_even_for_entitled_accounts(): void
    {
        $user = User::factory()->create(['projectforge_entitlement' => true]);
        config(['app.url' => 'https://configured-core.example.test']);
        foreach (['', 'http://forge.example.test', '//forge.example.test', 'javascript:alert(1)', 'https://user:password@forge.example.test', 'https://forge.example.test/?token=secret', 'https://forge.example.test/#secret', 'https://forge.example.test/private', 'https://request-core.example.test:8443', 'https://REQUEST-CORE.example.test.', 'https://configured-core.example.test'] as $url) {
            config(['workspace.forge_url' => $url]);
            $this->signedIn($user)->get('https://request-core.example.test/workspace')->assertInertia(fn (Assert $page) => $page
                ->where('workspace.forge.state', 'unavailable')->where('workspace.forge.url', null));
        }
    }

    public function test_public_pages_and_incomplete_second_factor_do_not_receive_workspace_context(): void
    {
        $user = User::factory()->create();
        $this->signedIn($user)->get('/profile')->assertInertia(fn (Assert $page) => $page->where('workspace.accountLabel', $user->email_normalized));
        $this->get('/')->assertInertia(fn (Assert $page) => $page->where('workspace', null));
        $admin = User::factory()->administrator()->create();
        $this->signedIn($admin)->get('/workspace')->assertRedirect('/login');
        $this->signedIn($admin, true)->get('/workspace')->assertInertia(fn (Assert $page) => $page->where('workspace.canAdmin', true));
    }
}
