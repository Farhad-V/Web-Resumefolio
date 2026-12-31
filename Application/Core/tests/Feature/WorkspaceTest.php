<?php

namespace Tests\Feature;

use App\Models\Profile;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Routing\Middleware\ThrottleRequests;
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
            ->where('applicationSummary.activeCount', 0)->where('applicationSummary.archivedCount', 0)
            ->where('applicationSummary.followupCount', 0)->has('applicationSummary.followups', 0)
            ->where('applicationSummary.outcomes', ['submitted' => 0, 'interview' => 0, 'offer' => 0, 'rejected' => 0,
                'responseCount' => 0, 'eligibleCount' => 0, 'responseRate' => null])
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

    public function test_dashboard_shows_only_current_owned_followups_and_caps_the_preview(): void
    {
        $this->withoutMiddleware(ThrottleRequests::class);
        $owner = User::factory()->create();
        $other = User::factory()->administrator()->create();
        $this->signedIn($owner);
        $ids = [];
        foreach ([5, 2, 4, 3, 1, 6] as $day) {
            $ids[$day] = $this->createDashboardApplication('Own application '.$day, '2030-01-0'.$day);
        }
        $this->createDashboardApplication('Own undated follow-up', null);
        $this->createDashboardApplication('No follow-up', null, null);
        $archived = $this->createDashboardApplication('Archived private application', '2029-01-01');
        $trashed = $this->createDashboardApplication('Trashed private application', '2029-01-01');
        $this->patchJson('/applications/'.$archived.'/archive', ['expectedVersion' => 2, 'archived' => true])->assertOk();
        $this->patchJson('/applications/'.$trashed.'/trash', ['expectedVersion' => 2, 'trashed' => true, 'confirmed' => true])->assertOk();

        $this->signedIn($other, true);
        $foreign = $this->createDashboardApplication('Foreign private application', '2029-01-01');
        $this->get('/workspace?ownerId='.$owner->getAuthIdentifier())->assertInertia(fn (Assert $page) => $page
            ->where('applicationSummary.activeCount', 1)->where('applicationSummary.followupCount', 1)
            ->has('applicationSummary.followups', 1)->where('applicationSummary.followups.0.id', $foreign));

        $this->signedIn($owner);
        $response = $this->get('/workspace?ownerId='.$other->getAuthIdentifier().'&page=2');
        $response->assertInertia(fn (Assert $page) => $page
            ->where('applicationSummary.activeCount', 8)->where('applicationSummary.archivedCount', 1)
            ->where('applicationSummary.followupCount', 7)->has('applicationSummary.followups', 5)
            ->where('applicationSummary.followups.0.id', $ids[1])->where('applicationSummary.followups.1.id', $ids[2])
            ->where('applicationSummary.followups.2.id', $ids[3])->where('applicationSummary.followups.3.id', $ids[4])
            ->where('applicationSummary.followups.4.id', $ids[5])->where('applicationSummary.followups.0.followUpTimezone', 'Europe/Berlin')
            ->where('applicationSummary.followups.0.nextAction', 'Check status')->missing('applicationSummary.followups.0.coverLetter'));
        $response->assertDontSee('Foreign private application')->assertDontSee('Archived private application')
            ->assertDontSee('Trashed private application')->assertDontSee('Private authored letter');
    }

    public function test_dashboard_outcomes_use_current_owner_stages_and_exclude_trash(): void
    {
        $this->withoutMiddleware(ThrottleRequests::class);
        $owner = User::factory()->create();
        $other = User::factory()->administrator()->create();
        $this->signedIn($owner);
        foreach (['submitted', 'submitted', 'interview', 'offer', 'rejected', 'withdrawn', 'ready'] as $index => $status) {
            $id = $this->createDashboardApplication('Application '.$index, null, null);
            $this->postJson('/applications/'.$id.'/progress', ['operationId' => (string) Uuid::uuid7(),
                'expectedVersion' => 2, 'status' => $status, 'offerOutcome' => null, 'reason' => null, 'effectiveAt' => null, 'confirmed' => true])->assertCreated();
            if ($status === 'rejected') {
                $this->patchJson('/applications/'.$id.'/archive', ['expectedVersion' => 3, 'archived' => true])->assertOk();
            }
        }
        // Inject a historical trashed stage to exercise the exclusion independently of the current trash guard.
        $trash = $this->createDashboardApplication('Trashed record', null, null);
        $this->patchJson('/applications/'.$trash.'/trash', ['expectedVersion' => 2, 'trashed' => true, 'confirmed' => true])->assertOk();
        DB::table('applications')->where('id', Uuid::fromString($trash)->getBytes())->update(['status' => 'submitted']);
        $this->signedIn($other, true);
        $foreign = $this->createDashboardApplication('Foreign application', null, null);
        $this->postJson('/applications/'.$foreign.'/progress', ['operationId' => (string) Uuid::uuid7(),
            'expectedVersion' => 2, 'status' => 'interview', 'offerOutcome' => null, 'reason' => null, 'effectiveAt' => null, 'confirmed' => true])->assertCreated();
        $this->signedIn($owner);
        $this->get('/workspace?ownerId='.$other->getAuthIdentifier())->assertInertia(fn (Assert $page) => $page
            ->where('applicationSummary.outcomes', ['submitted' => 2, 'interview' => 1, 'offer' => 1, 'rejected' => 1,
                'responseCount' => 3, 'eligibleCount' => 5, 'responseRate' => 60])
            ->where('applicationSummary.activeCount', 6)->where('applicationSummary.archivedCount', 1));
    }

    public function test_completed_reminder_remains_a_recorded_action_without_changing_outcome_totals(): void
    {
        $this->withoutMiddleware(ThrottleRequests::class);
        $owner = User::factory()->create();
        $foreignOwner = User::factory()->create();
        $this->signedIn($owner);
        $id = $this->createDashboardApplication('Own reminder', '2030-01-02');
        $this->postJson('/applications/'.$id.'/progress', ['operationId' => (string) Uuid::uuid7(),
            'expectedVersion' => 2, 'status' => 'interview', 'confirmed' => true])->assertCreated();
        $this->get('/workspace')->assertInertia(fn (Assert $page) => $page
            ->where('applicationSummary.followups.0.reminderCompleted', false)->where('applicationSummary.outcomes.interview', 1));
        $this->signedIn($foreignOwner);
        $foreign = $this->createDashboardApplication('Foreign reminder', '2029-01-02');
        $this->patchJson('/applications/'.$foreign.'/reminder', ['expectedVersion' => 2, 'confirmed' => true])->assertOk();
        $this->patchJson('/applications/'.$id.'/reminder', ['expectedVersion' => 3, 'confirmed' => true])->assertNotFound();
        $this->signedIn($owner);
        $this->patchJson('/applications/'.$id.'/reminder', ['expectedVersion' => 3, 'confirmed' => true])->assertOk();
        $this->patchJson('/applications/'.$id.'/reminder', ['expectedVersion' => 3, 'confirmed' => true])->assertConflict();
        $this->getJson('/workspace/applications?view=reminders')->assertOk()->assertJsonCount(0, 'applications.items');
        $response = $this->get('/workspace?ownerId='.$foreignOwner->getAuthIdentifier());
        $response->assertInertia(fn (Assert $page) => $page->where('applicationSummary.followupCount', 1)
            ->has('applicationSummary.followups', 1)->where('applicationSummary.followups.0.id', $id)
            ->where('applicationSummary.followups.0.reminderCompleted', true)->where('applicationSummary.followups.0.nextAction', 'Check status')
            ->where('applicationSummary.outcomes.interview', 1)->where('applicationSummary.outcomes.eligibleCount', 1)
            ->where('applicationSummary.outcomes.responseRate', 100));
        $response->assertDontSee('Foreign reminder');
    }

    private function createDashboardApplication(string $company, ?string $date, ?string $action = 'Check status'): string
    {
        $id = $this->postJson('/applications', ['operationId' => (string) Uuid::uuid7(), 'company' => $company, 'opportunityTitle' => 'Developer'])
            ->assertCreated()->json('application.id');
        $this->patchJson('/applications/'.$id.'/details', ['expectedVersion' => 1, 'company' => $company,
            'opportunityTitle' => 'Developer', 'opportunityUrl' => null, 'coverLetter' => 'Private authored letter',
            'nextAction' => $action, 'followUpDate' => $date, 'followUpTimezone' => $date === null ? null : 'Europe/Berlin'])->assertOk();

        return $id;
    }

    public function test_future_sections_report_unavailable_without_invented_records(): void
    {
        $user = User::factory()->create();
        foreach (['projectforge'] as $section) {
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
