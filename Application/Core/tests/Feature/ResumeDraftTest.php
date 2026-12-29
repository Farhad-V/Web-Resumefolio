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
use Tests\Concerns\CreatesRecoveryPublication;
use Tests\TestCase;

class ResumeDraftTest extends TestCase
{
    use AuthenticatesAccounts, CreatesRecoveryPublication, DatabaseTransactions;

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

    public function test_private_language_draft_trash_is_versioned_and_owner_scoped(): void
    {
        $owner = User::factory()->create();
        $profile = $this->source($owner);
        $id = $this->createResume($owner, $profile);
        $path = '/resumes/'.$id.'/drafts/en';
        $german = '/resumes/'.$id.'/drafts/de';
        $trash = '/workspace/resumes/trash';
        $this->post('/resumes/'.$id.'/drafts', ['locale' => 'de', 'expectedSourceVersion' => 1, 'selectedEntryIds' => []])->assertRedirect($german);
        $entries = $profile->content_json['entries'];
        $entries[0]['text'] = 'Private tailored wording';
        $this->patch($path, ['expectedVersion' => 1, 'entries' => $entries])->assertRedirect($path);
        $command = ['expectedVersion' => 2, 'trashed' => true, 'confirmed' => true];
        $this->get($path)->assertInertia(fn (Assert $p) => $p->where('canTrash', true));
        $this->patchJson($path.'/trash', [...$command, 'confirmed' => false])->assertUnprocessable();
        $this->patchJson($path.'/trash', [...$command, 'ownerId' => $owner->getAuthIdentifier()])->assertUnprocessable();
        $this->patchJson($path.'/trash', [...$command, 'expectedVersion' => 1])->assertConflict();
        $this->patchJson($path.'/trash', $command)->assertOk()->assertJsonPath('draft.version', 3);
        $this->patchJson($path.'/trash', [...$command, 'expectedVersion' => 3])->assertOk()->assertJsonPath('draft.version', 3);
        $this->get($path)->assertNotFound();
        $this->get($path.'/source')->assertNotFound();
        $this->getJson($path.'/publication')->assertNotFound();
        $this->patchJson($path, ['expectedVersion' => 3, 'entries' => []])->assertNotFound();
        $this->postJson('/resumes/'.$id.'/drafts', ['locale' => 'en', 'expectedSourceVersion' => 1, 'selectedEntryIds' => []])->assertConflict();
        $this->get($german)->assertInertia(fn (Assert $p) => $p->where('draft.version', 1)->has('draft.entries', 0));
        $this->get('/workspace/resumes')->assertInertia(fn (Assert $p) => $p->where('resumes.0.locales', ['de'])->where('resumes.0.retainedLocales', ['en']));
        $this->getJson($trash)->assertOk()->assertJsonCount(1, 'trash.items')->assertJsonPath('trash.items.0.locale', 'en')->assertJsonMissingPath('trash.items.0.entries');
        $restore = ['expectedVersion' => 3, 'trashed' => false, 'confirmed' => true];
        $other = User::factory()->administrator()->create();
        $this->signedIn($other, true);
        $this->getJson($trash)->assertOk()->assertJsonCount(0, 'trash.items');
        $this->patchJson($path.'/trash', $restore)->assertNotFound();
        $this->signedIn($owner);
        $this->patchJson($path.'/trash', [...$restore, 'expectedVersion' => 2])->assertConflict();
        $this->patch($path.'/trash', $restore)->assertRedirect($trash);
        $this->get($path)->assertInertia(fn (Assert $p) => $p->where('draft.version', 4)->where('draft.entries', $entries));
        $this->getJson($trash)->assertOk()->assertJsonCount(0, 'trash.items');
        foreach (['resume.draft_trashed' => 3, 'resume.draft_recovered' => 4] as $event => $version) {
            $audit = DB::table('audit_events')->where('actor_id', $owner->id)->where('event_type', $event)->sole();
            $metadata = json_decode($audit->metadata_json, true);
            $this->assertCount(2, $metadata);
            $this->assertSame($version, $metadata['version']);
            $this->assertSame('en', $metadata['locale']);
        }
    }

    public function test_trashed_draft_cannot_generate_a_new_pdf(): void
    {
        $owner = User::factory()->create();
        $id = $this->createResume($owner, $this->source($owner));
        $path = '/resumes/'.$id.'/drafts/en';
        $this->patchJson($path.'/trash', ['expectedVersion' => 1, 'trashed' => true, 'confirmed' => true])->assertOk();
        // Exercise the existing PDF throttle normally, with a separate actor from
        // the multi-command trash/recovery scenario.
        $this->postJson($path.'/pdfs', ['expectedVersion' => 2, 'operationId' => (string) Uuid::uuid7()])->assertNotFound();
        $this->assertSame(0, DB::table('generated_draft_pdfs')->where('owner_id', $owner->id)->count());
    }

    public function test_expired_draft_trash_cannot_be_restored_or_overwritten(): void
    {
        $owner = User::factory()->create();
        $id = $this->createResume($owner, $this->source($owner));
        $path = '/resumes/'.$id.'/drafts/en';
        $this->patchJson($path.'/trash', ['expectedVersion' => 1, 'trashed' => true, 'confirmed' => true])->assertOk();
        $this->freezeTime();
        $cutoff = now('UTC')->subDays(30);
        $draft = ResumeDraft::query()->where('owner_id', $owner->id)->sole();
        $draft->forceFill(['deleted_at' => $cutoff->copy()->addSecond()->format('Y-m-d H:i:s.u')])->save();
        $this->getJson('/workspace/resumes/trash')->assertOk()->assertJsonCount(1, 'trash.items');
        $draft->forceFill(['deleted_at' => $cutoff->format('Y-m-d H:i:s.u')])->save();
        $this->getJson('/workspace/resumes/trash')->assertOk()->assertJsonCount(0, 'trash.items');
        $this->patchJson($path.'/trash', ['expectedVersion' => 2, 'trashed' => false, 'confirmed' => true])->assertNotFound();
        $this->postJson('/resumes/'.$id.'/drafts', ['locale' => 'en', 'expectedSourceVersion' => 1, 'selectedEntryIds' => []])->assertConflict();
        $this->assertDatabaseHas('resume_drafts', ['id' => $draft->id, 'version' => 2]);
        $this->assertNotNull($draft->fresh()->deleted_at);
    }

    public function test_publication_and_application_references_block_trashing_draft(): void
    {
        $f = $this->recoveryPublication();
        $path = '/resumes/'.$f['resume'].'/drafts/en';
        $version = (int) ResumeDraft::query()->where('owner_id', $f['owner']->id)->sole()->version;
        $publication = $this->getJson($f['path'])->assertOk()->json('publication');
        $this->get($path)->assertInertia(fn (Assert $p) => $p->where('canTrash', false));
        $this->patchJson($path.'/trash', ['expectedVersion' => $version, 'trashed' => true, 'confirmed' => true])->assertConflict();
        $this->assertSame($publication, $this->getJson($f['path'])->assertOk()->json('publication'));

        $id = $this->createResume($f['owner'], Profile::query()->where('owner_id', $f['owner']->id)->sole());
        $this->postJson('/applications', ['operationId' => (string) Uuid::uuid7(), 'company' => 'Reference company', 'opportunityTitle' => 'Role', 'resumeId' => $id])->assertCreated();
        $this->patchJson('/resumes/'.$id.'/drafts/en/trash', ['expectedVersion' => 1, 'trashed' => true, 'confirmed' => true])->assertConflict();
    }

    public function test_trash_rejects_revoked_actor_and_rolls_back_audit_failure(): void
    {
        $owner = User::factory()->create();
        $id = $this->createResume($owner, $this->source($owner));
        $path = '/resumes/'.$id.'/drafts/en';
        $fail = true;
        DB::listen(function ($query) use (&$fail) {
            if ($fail && str_starts_with($query->sql, 'insert into `audit_events`') && in_array('resume.draft_trashed', $query->bindings, true)) {
                $fail = false;
                throw new \RuntimeException('Synthetic draft trash audit failure');
            }
        });
        $this->withoutExceptionHandling();
        try {
            $this->patchJson($path.'/trash', ['expectedVersion' => 1, 'trashed' => true, 'confirmed' => true]);
            $this->fail('Expected audit rollback');
        } catch (\RuntimeException $error) {
            $this->assertSame('Synthetic draft trash audit failure', $error->getMessage());
        }
        $this->withExceptionHandling();
        $draft = ResumeDraft::query()->where('owner_id', $owner->id)->sole();
        $this->assertDatabaseHas('resume_drafts', ['id' => $draft->id, 'version' => 1, 'deleted_at' => null]);
        $this->assertSame(0, DB::table('audit_events')->where('actor_id', $owner->id)->where('event_type', 'resume.draft_trashed')->count());
        $context = $this->contextFor($owner);
        $owner->increment('session_generation');
        try {
            app(ResumeDrafts::class)->changeTrash($owner, $context, $id, 'en', 1, true);
            $this->fail('A revoked writer must be denied under lock.');
        } catch (HttpException $error) {
            $this->assertSame(403, $error->getStatusCode());
        }
        $this->assertDatabaseHas('resume_drafts', ['id' => $draft->id, 'version' => 1, 'deleted_at' => null]);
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
