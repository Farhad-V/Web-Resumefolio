<?php

namespace Tests\Feature;

use App\Models\Resume;
use App\Models\User;
use App\Services\ResumeDrafts;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Inertia\Testing\AssertableInertia as Assert;
use Ramsey\Uuid\Uuid;
use Tests\Concerns\AuthenticatesAccounts;
use Tests\TestCase;

class ResumeEditorParityTest extends TestCase
{
    use AuthenticatesAccounts, DatabaseTransactions;

    private function saved(User $user, string $locale = 'en'): array
    {
        $drafts = app(ResumeDrafts::class);
        $context = $this->contextFor($user);
        $id = $drafts->create($user, 'Owner draft', $locale, 1, [], $context);
        $entryId = (string) Uuid::uuid7();
        $entries = [['id' => $entryId, 'text' => 'Real saved contract-test content']];
        $presentation = ['template' => 'formal', 'sections' => [['entryId' => $entryId, 'heading' => 'Experience', 'kind' => 'experience', 'artifactIds' => [], 'youtubeIds' => []]]];
        $drafts->save($user, $id, $locale, 1, $entries, $context, [], [], $presentation);

        return [$id, $entries, $presentation];
    }

    public function test_editor_picker_lists_only_current_owners_active_language_drafts(): void
    {
        $owner = User::factory()->create();
        [$id] = $this->saved($owner);
        $other = User::factory()->create();
        $this->saved($other);
        $this->signedIn($owner)->get('/resumes/'.$id.'/drafts/en')->assertInertia(fn (Assert $page) => $page
            ->where('editorNavigation.sourceVersion', 1)->has('editorNavigation.drafts', 1)
            ->where('editorNavigation.drafts.0.resumeId', $id)->where('editorNavigation.drafts.0.locale', 'en'));
    }

    public function test_resume_index_exposes_owner_scoped_versioned_trash_controls(): void
    {
        $owner = User::factory()->create();
        [$id] = $this->saved($owner);
        $this->saved(User::factory()->create());
        $this->signedIn($owner)->get('/workspace/resumes')->assertInertia(fn (Assert $page) => $page
            ->has('resumes', 1)->where('resumes.0.id', $id)->has('resumes.0.drafts', 1)
            ->where('resumes.0.drafts.0.locale', 'en')->where('resumes.0.drafts.0.version', 2)->where('resumes.0.drafts.0.canTrash', true));
        $this->patch('/resumes/'.$id.'/drafts/en/trash', ['expectedVersion' => 2, 'trashed' => true, 'confirmed' => false])->assertSessionHasErrors('confirmed');
        $this->get('/workspace/resumes')->assertInertia(fn (Assert $page) => $page->has('resumes.0.drafts', 1));
        $this->patch('/resumes/'.$id.'/drafts/en/trash', ['expectedVersion' => 2, 'trashed' => true, 'confirmed' => true])->assertRedirect('/workspace/resumes/trash');
        $this->get('/workspace/resumes')->assertInertia(fn (Assert $page) => $page->has('resumes.0.drafts', 0));
    }

    public function test_copy_uses_saved_sections_and_creates_an_independent_version_one_draft(): void
    {
        $owner = User::factory()->create();
        [$id, $entries, $presentation] = $this->saved($owner);
        $this->signedIn($owner)->post('/resumes', ['title' => 'Independent copy', 'locale' => 'en', 'expectedSourceVersion' => 1, 'selectedEntryIds' => [],
            'copyFrom' => ['resumeId' => $id, 'locale' => 'en', 'expectedVersion' => 2]])->assertRedirect();
        $copy = Resume::query()->where('owner_id', $owner->id)->where('title', 'Independent copy')->sole();
        $copyId = (string) Uuid::fromBytes($copy->id);
        $this->get('/resumes/'.$copyId.'/drafts/en')->assertInertia(fn (Assert $page) => $page
            ->where('draft.version', 1)->where('draft.entries', $entries)->where('draft.presentation', $presentation));
        $this->patch('/resumes/'.$copyId.'/drafts/en', ['expectedVersion' => 1, 'entries' => [['id' => $entries[0]['id'], 'text' => 'Changed only in copy']]])->assertRedirect();
        $this->get('/resumes/'.$id.'/drafts/en')->assertInertia(fn (Assert $page) => $page->where('draft.version', 2)->where('draft.entries', $entries));
        $this->get('/resumes/'.$copyId.'/drafts/de')->assertNotFound();
    }

    public function test_stale_copy_creates_no_partial_resume(): void
    {
        $owner = User::factory()->create();
        [$id] = $this->saved($owner);
        $count = Resume::query()->where('owner_id', $owner->id)->count();
        $this->signedIn($owner)->postJson('/resumes', ['title' => 'Stale copy', 'locale' => 'en', 'expectedSourceVersion' => 1, 'selectedEntryIds' => [],
            'copyFrom' => ['resumeId' => $id, 'locale' => 'en', 'expectedVersion' => 1]])->assertConflict();
        $this->assertSame($count, Resume::query()->where('owner_id', $owner->id)->count());
    }

    public function test_incomplete_copy_instructions_are_rejected_without_creating_a_resume(): void
    {
        $owner = User::factory()->create();
        [$id] = $this->saved($owner);
        $this->signedIn($owner);
        foreach ([[], ['resumeId' => $id], ['resumeId' => $id, 'locale' => 'en']] as $copy) {
            $this->postJson('/resumes', ['title' => 'Invalid copy', 'locale' => 'en', 'expectedSourceVersion' => 1, 'selectedEntryIds' => [], 'copyFrom' => $copy])->assertUnprocessable();
        }
        $this->assertSame(1, Resume::query()->where('owner_id', $owner->id)->count());
    }

    public function test_copy_denies_foreign_drafts_and_cross_language_substitution(): void
    {
        $owner = User::factory()->create();
        [$id] = $this->saved($owner);
        $other = User::factory()->create();
        $payload = ['title' => 'Denied copy', 'locale' => 'en', 'expectedSourceVersion' => 1, 'selectedEntryIds' => [], 'copyFrom' => ['resumeId' => $id, 'locale' => 'en', 'expectedVersion' => 2]];
        $this->signedIn($other)->postJson('/resumes', $payload)->assertNotFound();
        $this->assertSame(0, Resume::query()->where('owner_id', $other->id)->count());
        $this->signedIn($owner)->postJson('/resumes', [...$payload, 'locale' => 'de'])->assertUnprocessable();
        $this->assertSame(1, Resume::query()->where('owner_id', $owner->id)->count());
    }
}
