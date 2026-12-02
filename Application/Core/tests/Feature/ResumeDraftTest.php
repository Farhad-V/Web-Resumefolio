<?php

namespace Tests\Feature;

use App\Models\Profile;
use App\Models\Resume;
use App\Models\ResumeDraft;
use App\Models\User;
use App\Services\ResumeDrafts;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;
use Ramsey\Uuid\Uuid;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\Concerns\AuthenticatesAccounts;
use Tests\TestCase;

class ResumeDraftTest extends TestCase
{
    use AuthenticatesAccounts, DatabaseTransactions;

    private function source(User $user, array $texts = ['First source', 'Second source']): Profile
    {
        $profile = Profile::query()->where('owner_id', $user->id)->sole();
        $profile->forceFill(['content_json' => ['entries' => array_map(fn ($text) => ['id' => (string) Uuid::uuid7(), 'text' => $text], $texts)]])->save();

        return $profile;
    }

    private function createResume(User $user, Profile $profile): string
    {
        $this->signedIn($user)->post('/resumes', ['title' => 'Developer application', 'locale' => 'en', 'expectedSourceVersion' => (int) $profile->version, 'selectedEntryIds' => array_column($profile->content_json['entries'], 'id')])->assertRedirect();

        return (string) Uuid::fromBytes(Resume::query()->where('owner_id', $user->id)->orderByDesc('id')->firstOrFail()->id);
    }

    public function test_create_and_list_real_private_drafts_in_selected_language(): void
    {
        $user = User::factory()->create();
        $profile = $this->source($user);
        $this->signedIn($user)->get('/workspace/resumes')->assertInertia(fn (Assert $p) => $p->component('ResumeIndex')->has('resumes', 0));
        $id = $this->createResume($user, $profile);
        $this->get('/resumes/'.$id.'/drafts/en')->assertInertia(fn (Assert $p) => $p->component('ResumeEditor')->where('draft.locale', 'en')->where('draft.version', 1)->where('draft.entries', $profile->content_json['entries']))->assertHeader('Cache-Control', 'no-store, private');
        $this->get('/workspace/resumes')->assertInertia(fn (Assert $p) => $p->has('resumes', 1)->where('resumes.0.title', 'Developer application'));
        $this->assertDatabaseCount('resume_drafts', 1);
        $this->get('/resumes/'.$id.'/drafts/de')->assertNotFound();
    }

    public function test_language_variants_and_other_resumes_keep_independent_overrides(): void
    {
        $user = User::factory()->create();
        $profile = $this->source($user);
        $first = $this->createResume($user, $profile);
        $second = $this->createResume($user, $profile);
        $entries = $profile->content_json['entries'];
        $entries[0]['text'] = 'Tailored English override';
        $this->patch('/resumes/'.$first.'/drafts/en', ['expectedVersion' => 1, 'entries' => $entries])->assertSessionHasNoErrors();
        $this->post('/resumes/'.$first.'/drafts', ['locale' => 'de', 'expectedSourceVersion' => 1, 'selectedEntryIds' => []])->assertSessionHasNoErrors();
        $german = [['id' => (string) Uuid::uuid7(), 'text' => 'Manuell verfasster deutscher Text']];
        $this->patch('/resumes/'.$first.'/drafts/de', ['expectedVersion' => 1, 'entries' => $german])->assertSessionHasNoErrors();
        $this->get('/resumes/'.$first.'/drafts/en')->assertInertia(fn (Assert $p) => $p->where('draft.entries', $entries));
        $this->get('/resumes/'.$second.'/drafts/en')->assertInertia(fn (Assert $p) => $p->where('draft.entries', $profile->content_json['entries']));
        $this->get('/resumes/'.$first.'/drafts/de')->assertInertia(fn (Assert $p) => $p->where('draft.entries', $german));
        $this->assertSame(1, (int) $profile->fresh()->version);
        $this->postJson('/resumes/'.$first.'/drafts', ['locale' => 'de', 'expectedSourceVersion' => 1, 'selectedEntryIds' => []])->assertConflict();
    }

    public function test_preview_does_not_mutate_and_apply_changes_only_selected_entries(): void
    {
        $user = User::factory()->create();
        $profile = $this->source($user);
        $id = $this->createResume($user, $profile);
        $original = $profile->content_json['entries'];
        $override = $original;
        $override[1]['text'] = 'Keep this independent override';
        $this->patch('/resumes/'.$id.'/drafts/en', ['expectedVersion' => 1, 'entries' => $override]);
        $changed = $original;
        $changed[0]['text'] = 'New source content';
        $changed[1]['text'] = 'Another changed source';
        $this->patch('/profiles/'.Uuid::fromBytes($profile->id), ['expectedVersion' => 1, 'entries' => $changed]);
        $this->get('/resumes/'.$id.'/drafts/en/source')->assertInertia(fn (Assert $p) => $p->component('ResumeSource')->where('draft.version', 2)->where('sourceVersion', 2)->where('changes.0.sourceText', 'New source content')->where('changes.1.draftText', 'Keep this independent override')->where('changes.1.protectedOverride', true));
        $this->postJson('/resumes/'.$id.'/drafts/en/apply', ['expectedVersion' => 2, 'expectedSourceVersion' => 2, 'selectedEntryIds' => [$original[1]['id']]])->assertUnprocessable();
        $this->get('/resumes/'.$id.'/drafts/en')->assertInertia(fn (Assert $p) => $p->where('draft.entries', $override)->where('draft.version', 2));
        $this->post('/resumes/'.$id.'/drafts/en/apply', ['expectedVersion' => 2, 'expectedSourceVersion' => 2, 'selectedEntryIds' => [$original[0]['id']]])->assertSessionHasNoErrors();
        $override[0]['text'] = 'New source content';
        $this->get('/resumes/'.$id.'/drafts/en')->assertInertia(fn (Assert $p) => $p->where('draft.entries', $override)->where('draft.version', 3));
        $this->assertSame($changed, $profile->fresh()->content_json['entries']);
        $this->assertDatabaseMissing('audit_events', ['event_type' => 'resume.published']);
    }

    public function test_stale_source_or_draft_apply_and_stale_saves_never_overwrite(): void
    {
        $user = User::factory()->create();
        $profile = $this->source($user);
        $id = $this->createResume($user, $profile);
        $this->patch('/resumes/'.$id.'/drafts/en', ['expectedVersion' => 1, 'entries' => []]);
        $this->patchJson('/resumes/'.$id.'/drafts/en', ['expectedVersion' => 1, 'entries' => $profile->content_json['entries']])->assertConflict();
        foreach ([[1, 1], [2, 9]] as [$draftVersion, $sourceVersion]) {
            $this->postJson('/resumes/'.$id.'/drafts/en/apply', ['expectedVersion' => $draftVersion, 'expectedSourceVersion' => $sourceVersion, 'selectedEntryIds' => [$profile->content_json['entries'][0]['id']]])->assertConflict();
        }
        $this->postJson('/resumes', ['title' => 'Stale creation', 'locale' => 'de', 'expectedSourceVersion' => 9, 'selectedEntryIds' => []])->assertConflict();
        $this->assertDatabaseCount('resumes', 1);
        $this->get('/resumes/'.$id.'/drafts/en')->assertInertia(fn (Assert $p) => $p->where('draft.version', 2)->has('draft.entries', 0));
    }

    public function test_unselected_source_deletion_and_addition_leave_draft_intact_until_explicit_apply(): void
    {
        $user = User::factory()->create();
        $profile = $this->source($user);
        $id = $this->createResume($user, $profile);
        $original = $profile->content_json['entries'];
        $added = ['id' => (string) Uuid::uuid7(), 'text' => 'New skill'];
        $this->patch('/profiles/'.Uuid::fromBytes($profile->id), ['expectedVersion' => 1, 'entries' => [$original[1], $added]]);
        $this->get('/resumes/'.$id.'/drafts/en/source')->assertInertia(fn (Assert $p) => $p->where('changes.0.sourceText', null));
        $this->post('/resumes/'.$id.'/drafts/en/apply', ['expectedVersion' => 1, 'expectedSourceVersion' => 2, 'selectedEntryIds' => [$added['id']]])->assertSessionHasNoErrors();
        $this->get('/resumes/'.$id.'/drafts/en')->assertInertia(fn (Assert $p) => $p->where('draft.entries', [...$original, $added]));
        $this->post('/resumes/'.$id.'/drafts/en/apply', ['expectedVersion' => 2, 'expectedSourceVersion' => 2, 'selectedEntryIds' => [$original[0]['id']]])->assertSessionHasNoErrors();
        $this->get('/resumes/'.$id.'/drafts/en')->assertInertia(fn (Assert $p) => $p->where('draft.entries', [$original[1], $added]));
    }

    public function test_cross_user_admin_and_revoked_session_cannot_read_or_change_drafts(): void
    {
        $user = User::factory()->create();
        $profile = $this->source($user);
        $id = $this->createResume($user, $profile);
        foreach ([User::factory()->create(), User::factory()->administrator()->create()] as $other) {
            $this->signedIn($other, $other->is_admin);
            $this->get('/workspace/resumes')->assertInertia(fn (Assert $p) => $p->has('resumes', 0));
            $this->get('/resumes/'.$id.'/drafts/en')->assertNotFound();
            $this->get('/resumes/'.$id.'/drafts/en/source')->assertNotFound();
            $this->patchJson('/resumes/'.$id.'/drafts/en', [])->assertNotFound();
            $this->postJson('/resumes/'.$id.'/drafts/en/apply', [])->assertNotFound();
            $this->postJson('/resumes/'.$id.'/drafts', [])->assertNotFound();
        }
        $context = $this->contextFor($user);
        DB::table('users')->where('id', $user->id)->update(['session_generation' => 2]);
        try {
            app(ResumeDrafts::class)->save($user, $id, 'en', 1, [], $context);
            $this->fail('A revoked writer must be denied under lock.');
        } catch (HttpException $e) {
            $this->assertSame(403, $e->getStatusCode());
        }
        $this->assertSame(1, (int) ResumeDraft::query()->sole()->version);
    }

    public function test_invalid_selection_locale_and_injected_authority_are_rejected(): void
    {
        $user = User::factory()->create();
        $profile = $this->source($user);
        $id = $this->createResume($user, $profile);
        $this->postJson('/resumes', ['title' => 'Invalid', 'locale' => 'fr', 'expectedSourceVersion' => 1, 'selectedEntryIds' => []])->assertUnprocessable();
        $this->postJson('/resumes', ['title' => 'Invalid', 'locale' => 'en', 'expectedSourceVersion' => 1, 'selectedEntryIds' => [(string) Uuid::uuid7()]])->assertUnprocessable();
        $this->patchJson('/resumes/'.$id.'/drafts/en', ['expectedVersion' => 1, 'entries' => [], 'owner_id' => $user->getAuthIdentifier()])->assertUnprocessable();
        $this->postJson('/resumes/'.$id.'/drafts/en/apply', ['expectedVersion' => 1, 'expectedSourceVersion' => 1, 'selectedEntryIds' => []])->assertUnprocessable();
        $this->patchJson('/resumes/'.$id.'/drafts/en', ['expectedVersion' => 1, 'entries' => [['id' => (string) Uuid::uuid7(), 'text' => str_repeat('x', 2001)]]])->assertUnprocessable();
        $this->get('/resumes/not-a-uuid/drafts/en')->assertNotFound();
        $this->get('/resumes/'.$id.'/drafts/fr')->assertNotFound();
        $this->assertSame(1, (int) ResumeDraft::query()->sole()->version);
    }

    public function test_draft_routes_require_current_session_and_administrator_factor(): void
    {
        $user = User::factory()->create();
        $profile = $this->source($user);
        $id = $this->createResume($user, $profile);
        $this->post('/logout');
        $this->get('/workspace/resumes')->assertRedirect('/login');
        $this->get('/resumes/'.$id.'/drafts/en')->assertRedirect('/login');
        $this->signedIn($user);
        DB::table('users')->where('id', $user->id)->update(['session_generation' => 2]);
        $this->postJson('/resumes/'.$id.'/drafts/en/apply', ['expectedVersion' => 1, 'expectedSourceVersion' => 1, 'selectedEntryIds' => [$profile->content_json['entries'][0]['id']]])->assertRedirect('/login');
        $admin = User::factory()->administrator()->create();
        $this->signedIn($admin)->get('/workspace/resumes')->assertRedirect('/login');
        $this->assertSame(1, (int) ResumeDraft::query()->sole()->version);
    }

    public function test_version_limit_and_duplicate_entry_selection_do_not_mutate(): void
    {
        $user = User::factory()->create();
        $profile = $this->source($user);
        $id = $this->createResume($user, $profile);
        $entryId = $profile->content_json['entries'][0]['id'];
        $this->postJson('/resumes/'.$id.'/drafts/en/apply', ['expectedVersion' => 1, 'expectedSourceVersion' => 1, 'selectedEntryIds' => [$entryId, $entryId]])->assertUnprocessable();
        $draft = ResumeDraft::query()->sole();
        $draft->forceFill(['version' => 9007199254740991])->save();
        $this->patchJson('/resumes/'.$id.'/drafts/en', ['expectedVersion' => 9007199254740991, 'entries' => []])->assertConflict();
        $this->assertSame($profile->content_json['entries'], $draft->fresh()->content_json['entries']);
        $this->assertSame(9007199254740991, (int) $draft->fresh()->version);
    }
}
