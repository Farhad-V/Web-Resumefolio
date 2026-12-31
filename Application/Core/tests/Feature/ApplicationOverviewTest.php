<?php

namespace Tests\Feature;

use App\Models\Resume;
use App\Models\User;
use App\Services\SubmittedMaterialVerifier;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Facades\DB;
use Ramsey\Uuid\Uuid;
use Tests\Concerns\AuthenticatesAccounts;
use Tests\Concerns\CreatesRecoveryPublication;
use Tests\TestCase;

class ApplicationOverviewTest extends TestCase
{
    use AuthenticatesAccounts, CreatesRecoveryPublication, DatabaseTransactions;

    private function fixture(): array
    {
        $this->withoutMiddleware(ThrottleRequests::class);
        $f = $this->recoveryPublication();
        $this->post('/resumes', ['title' => 'Next private resume', 'locale' => 'en', 'expectedSourceVersion' => 1, 'selectedEntryIds' => []])->assertRedirect();
        $next = (string) Uuid::fromBytes(Resume::query()->where('owner_id', $f['owner']->id)->where('title', 'Next private resume')->sole()->id);
        $command = ['operationId' => (string) Uuid::uuid7(), 'company' => 'Original company', 'opportunityTitle' => 'Original role'];
        $base = '/resumes/'.$f['resume'].'/submission-contexts';
        $id = $this->postJson($base, $command)->assertCreated()->json('application.id');

        return [...$f, 'next' => $next, 'id' => $id, 'base' => $base, 'old' => $base.'/'.$id, 'new' => '/resumes/'.$next.'/submission-contexts/'.$id, 'command' => $command];
    }

    public function test_overview_is_owner_scoped_paginated_and_has_no_letter_or_material_payload(): void
    {
        $f = $this->fixture();
        for ($i = 0; $i < 20; $i++) {
            $this->postJson($f['base'], [...$f['command'], 'operationId' => (string) Uuid::uuid7(), 'company' => 'Own company '.$i])->assertCreated();
        }
        $first = $this->getJson('/workspace/applications')->assertOk()->assertJsonCount(20, 'applications.items')->assertJsonMissingPath('applications.items.0.coverLetter')->json('applications');
        $this->getJson($first['next'])->assertOk()->assertJsonCount(1, 'applications.items')->assertJsonPath('applications.items.0.id', $f['id']);
        $this->signedIn(User::factory()->create());
        $this->getJson('/workspace/applications?ownerId='.$f['owner']->getAuthIdentifier())->assertOk()->assertJsonCount(0, 'applications.items')->assertJsonCount(0, 'applications.resumes.items');
        $this->getJson('/applications/'.$f['id'])->assertNotFound();
        $this->patchJson('/applications/'.$f['id'].'/resume', ['expectedVersion' => 1, 'resumeId' => $f['next']])->assertNotFound();
    }

    public function test_search_and_followup_filters_apply_before_pagination_and_remain_owner_scoped(): void
    {
        $f = $this->fixture();
        $this->patchJson($f['old'].'/details', [
            'expectedVersion' => 1, 'company' => 'North 100% Studio', 'opportunityTitle' => 'Original role',
            'opportunityUrl' => null, 'coverLetter' => 'Private letter only', 'nextAction' => 'Check portal',
            'followUpDate' => '2027-03-28', 'followUpTimezone' => 'Europe/Berlin',
        ])->assertOk();
        for ($i = 0; $i < 21; $i++) {
            $this->postJson($f['base'], [...$f['command'], 'operationId' => (string) Uuid::uuid7(), 'company' => 'North 100X Studio '.$i])->assertCreated();
        }
        $this->getJson('/workspace/applications?q=100%25')->assertOk()->assertJsonCount(1, 'applications.items')
            ->assertJsonPath('applications.items.0.id', $f['id']);
        $this->getJson('/workspace/applications?q=private+letter')->assertOk()->assertJsonCount(0, 'applications.items');
        $this->getJson('/workspace/applications?q=CHECK+PORTAL&view=followups&scope=active&status=preparing')
            ->assertOk()->assertJsonCount(1, 'applications.items')->assertJsonPath('applications.items.0.followUpDate', '2027-03-28');
        $this->getJson('/workspace/applications?view=followups&status=interview')->assertOk()->assertJsonCount(0, 'applications.items');
        $this->get('/workspace/applications?view=followups&scope=active')->assertInertia(fn ($page) => $page
            ->component('ApplicationIndex')->where('applications.filters.view', 'followups')
            ->where('applications.items.0.id', $f['id']));

        $first = $this->getJson('/workspace/applications?q=north&status=preparing&scope=active')
            ->assertOk()->assertJsonCount(20, 'applications.items')->json('applications');
        $this->assertNotNull($first['next']);
        $this->getJson($first['next'])->assertOk()->assertJsonCount(2, 'applications.items')->assertJsonPath('applications.filters.q', 'north')
            ->assertJsonPath('applications.filters.status', 'preparing')->assertJsonPath('applications.filters.scope', 'active');

        DB::table('applications')->where('id', Uuid::fromString($f['id'])->getBytes())->update(['archived_at' => now()]);
        $this->getJson('/workspace/applications?view=followups&scope=active')->assertOk()->assertJsonCount(0, 'applications.items');
        $this->getJson('/workspace/applications?view=followups&scope=archived')->assertOk()->assertJsonCount(1, 'applications.items')
            ->assertJsonPath('applications.items.0.archived', true);
        $this->signedIn(User::factory()->create());
        $this->getJson('/workspace/applications?q=north&view=followups&scope=archived')->assertOk()->assertJsonCount(0, 'applications.items');
        $this->getJson('/workspace/applications?status=unknown')->assertUnprocessable();
        $this->getJson('/workspace/applications?q%5B%5D=north')->assertUnprocessable();
    }

    public function test_followup_cutoff_is_inclusive_excludes_undated_and_persists_across_pages(): void
    {
        $f = $this->fixture();
        $setDate = function (string $id, ?string $date): void {
            DB::table('applications')->where('id', Uuid::fromString($id)->getBytes())->update([
                'follow_up_date' => $date, 'follow_up_timezone' => $date === null ? null : 'Europe/Berlin',
                'next_action' => 'Check portal',
            ]);
        };
        $setDate($f['id'], '2027-01-15');
        for ($i = 0; $i < 20; $i++) {
            $id = $this->postJson($f['base'], [...$f['command'], 'operationId' => (string) Uuid::uuid7()])->assertCreated()->json('application.id');
            $setDate($id, '2027-01-14');
        }
        foreach (['2027-01-16', null] as $date) {
            $id = $this->postJson($f['base'], [...$f['command'], 'operationId' => (string) Uuid::uuid7()])->assertCreated()->json('application.id');
            $setDate($id, $date);
        }
        $path = '/workspace/applications?view=followups&scope=active&status=preparing&dueBy=2027-01-15';
        $first = $this->getJson($path)->assertOk()->assertJsonCount(20, 'applications.items')->json('applications');
        $this->assertNotNull($first['next']);
        $this->getJson($first['next'])->assertOk()->assertJsonCount(1, 'applications.items')
            ->assertJsonPath('applications.items.0.id', $f['id'])->assertJsonPath('applications.filters.dueBy', '2027-01-15');
        $this->get('/workspace/applications?view=followups&dueBy=2027-01-15')->assertInertia(fn ($page) => $page
            ->component('ApplicationIndex')->where('applications.filters.dueBy', '2027-01-15'));
        $this->getJson('/workspace/applications?dueBy=2027-02-30')->assertUnprocessable();
        $this->getJson('/workspace/applications?dueBy%5B%5D=2027-01-15')->assertUnprocessable();
        $this->signedIn(User::factory()->create());
        $this->getJson($path)->assertOk()->assertJsonCount(0, 'applications.items');
    }

    public function test_explicit_reassociation_keeps_identity_details_and_original_create_replay(): void
    {
        $f = $this->fixture();
        $this->patchJson('/applications/'.$f['id'].'/resume', ['expectedVersion' => 1, 'resumeId' => $f['next']])->assertOk()->assertJsonPath('resumeId', $f['next']);
        $this->get('/applications/'.$f['id'])->assertRedirect($f['new'].'/details');
        $this->getJson($f['old'])->assertNotFound();
        $this->getJson($f['new'])->assertOk()->assertJsonPath('application.version', 2)->assertJsonPath('application.company', 'Original company');
        $this->postJson($f['base'], $f['command'])->assertCreated()->assertJsonPath('application.id', $f['id']);
        $this->patchJson('/applications/'.$f['id'].'/resume', ['expectedVersion' => 1, 'resumeId' => $f['resume']])->assertConflict();
        $this->patchJson('/applications/'.$f['id'].'/resume', ['expectedVersion' => 2, 'resumeId' => $f['next']])->assertOk();
        $this->getJson($f['new'])->assertOk()->assertJsonPath('application.version', 2);
        $this->patch('/applications/'.$f['id'].'/resume', ['expectedVersion' => 2, 'resumeId' => $f['resume']])->assertRedirect($f['old'].'/details')->assertSessionHas('status', 'Associated resume saved. Previous material records are unchanged.');
    }

    public function test_invalid_foreign_archived_targets_and_revoked_writes_do_not_move_application(): void
    {
        $f = $this->fixture();
        $this->patchJson('/applications/'.$f['id'].'/resume', ['expectedVersion' => 1, 'resumeId' => (string) Uuid::uuid7()])->assertNotFound();
        $other = User::factory()->create();
        $this->signedIn($other)->post('/resumes', ['title' => 'Foreign private resume', 'locale' => 'en', 'expectedSourceVersion' => 1, 'selectedEntryIds' => []])->assertRedirect();
        $foreign = (string) Uuid::fromBytes(Resume::query()->where('owner_id', $other->id)->sole()->id);
        $this->signedIn($f['owner'])->patchJson('/applications/'.$f['id'].'/resume', ['expectedVersion' => 1, 'resumeId' => $foreign])->assertNotFound();
        $this->getJson('/applications/'.$f['id'].'/resume')->assertOk()->assertJsonCount(2, 'application.resumes.items')->assertDontSee('Foreign private resume');
        $this->patchJson('/applications/'.$f['id'].'/resume', ['expectedVersion' => 1, 'resumeId' => $f['next'], 'status' => 'submitted'])->assertUnprocessable();
        DB::table('resumes')->where('id', Uuid::fromString($f['next'])->getBytes())->update(['archived_at' => now()]);
        $this->patchJson('/applications/'.$f['id'].'/resume', ['expectedVersion' => 1, 'resumeId' => $f['next']])->assertNotFound();
        $f['owner']->increment('session_generation');
        $this->patchJson('/applications/'.$f['id'].'/resume', ['expectedVersion' => 1, 'resumeId' => $f['next']])->assertRedirect('/login');
        $this->assertDatabaseHas('applications', ['id' => Uuid::fromString($f['id'])->getBytes(), 'resume_id' => Uuid::fromString($f['resume'])->getBytes(), 'version' => 1]);
    }

    public function test_completed_actual_set_and_pending_projection_survive_current_resume_change(): void
    {
        $f = $this->fixture();
        $pdf = $this->postJson($f['path'].'/pdfs', ['operationId' => (string) Uuid::uuid7()])->assertCreated()->json('rendition.artifactId');
        $input = ['expectedVersion' => 1, 'locale' => 'en', 'resumeMode' => 'generated', 'resumeArtifactId' => $pdf, 'coverLetterKind' => 'none',
            'supportingArtifactIds' => [], 'submittedAt' => '2026-12-05T12:00:00Z', 'submittedTimezone' => 'Europe/Berlin', 'channel' => 'manual'];
        $review = $this->postJson($f['old'].'/review', $input)->assertOk()->json('review.captureReview');
        $capture = $this->postJson($f['old'].'/captures', ['operationId' => (string) Uuid::uuid7(), 'captureReview' => $review, 'confirmedActual' => true])->assertCreated()->json('capture');
        $event = $this->getJson($f['old'].'/events/'.$capture['eventId'])->assertOk()->json('event');
        $bytes = $this->get($f['old'].'/events/'.$capture['eventId'].'/files/'.$pdf)->assertOk()->getContent();
        $this->patchJson('/applications/'.$f['id'].'/resume', ['expectedVersion' => 2, 'resumeId' => $f['next']])->assertOk();
        $this->assertSame($event, $this->getJson($f['new'].'/events/'.$capture['eventId'])->assertOk()->json('event'));
        $this->get($f['new'].'/events/'.$capture['eventId'].'/files/'.$pdf)->assertOk()->assertContent($bytes);
        $this->postJson($f['new'].'/captures/'.$capture['id'].'/reconcile')->assertOk()->assertJsonPath('capture.state', 'complete');
        $this->postJson($f['new'].'/review', [...$input, 'expectedVersion' => 3])->assertUnprocessable();
    }

    public function test_reminder_completion_preserves_exact_actual_submission_and_blocks_during_capture(): void
    {
        $f = $this->fixture();
        $this->patchJson($f['old'].'/details', [
            'expectedVersion' => 1, 'company' => 'Original company', 'opportunityTitle' => 'Original role',
            'opportunityUrl' => null, 'coverLetter' => null, 'nextAction' => 'Check portal',
            'followUpDate' => '2027-03-28', 'followUpTimezone' => 'Europe/Berlin',
        ])->assertOk();
        $pdf = $this->postJson($f['path'].'/pdfs', ['operationId' => (string) Uuid::uuid7()])->assertCreated()->json('rendition.artifactId');
        $input = ['expectedVersion' => 2, 'locale' => 'en', 'resumeMode' => 'generated', 'resumeArtifactId' => $pdf, 'coverLetterKind' => 'none',
            'supportingArtifactIds' => [], 'submittedAt' => '2026-12-05T12:00:00Z', 'submittedTimezone' => 'Europe/Berlin', 'channel' => 'manual'];
        $review = $this->postJson($f['old'].'/review', $input)->assertOk()->json('review.captureReview');
        $path = '/applications/'.$f['id'].'/reminder';
        $probe = function () use ($path) {
            $this->patchJson($path, ['expectedVersion' => 2, 'confirmed' => true])->assertConflict();
        };
        app()->instance(SubmittedMaterialVerifier::class, new class($probe) extends SubmittedMaterialVerifier
        {
            public function __construct(private \Closure $probe) {}

            public function verify(string $owner, array $files): void
            {
                ($this->probe)();
                parent::verify($owner, $files);
            }
        });
        $capture = $this->postJson($f['old'].'/captures', ['operationId' => (string) Uuid::uuid7(), 'captureReview' => $review, 'confirmedActual' => true])->assertCreated()->json('capture');
        $event = $this->getJson($f['old'].'/events/'.$capture['eventId'])->assertOk()->json('event');
        $bytes = $this->get($f['old'].'/events/'.$capture['eventId'].'/files/'.$pdf)->assertOk()->getContent();
        $this->patchJson($path, ['expectedVersion' => 3, 'confirmed' => true])->assertOk()->assertJsonPath('application.version', 4);
        $this->assertSame($event, $this->getJson($f['old'].'/events/'.$capture['eventId'])->assertOk()->json('event'));
        $this->get($f['old'].'/events/'.$capture['eventId'].'/files/'.$pdf)->assertOk()->assertContent($bytes);
        $this->postJson($f['old'].'/captures/'.$capture['id'].'/reconcile')->assertOk()->assertJsonPath('capture.state', 'complete');
    }

    public function test_processing_capture_blocks_reassociation_at_actual_verifier_boundary(): void
    {
        $f = $this->fixture();
        $pdf = $this->postJson($f['path'].'/pdfs', ['operationId' => (string) Uuid::uuid7()])->assertCreated()->json('rendition.artifactId');
        $input = ['expectedVersion' => 1, 'locale' => 'en', 'resumeMode' => 'generated', 'resumeArtifactId' => $pdf, 'coverLetterKind' => 'none', 'supportingArtifactIds' => [],
            'submittedAt' => '2026-12-05T12:00:00Z', 'submittedTimezone' => 'Europe/Berlin', 'channel' => 'manual'];
        $review = $this->postJson($f['old'].'/review', $input)->assertOk()->json('review.captureReview');
        $probe = function () use ($f) {
            $this->patchJson('/applications/'.$f['id'].'/resume', ['expectedVersion' => 1, 'resumeId' => $f['next']])->assertConflict();
            $this->patchJson('/applications/'.$f['id'].'/archive', ['expectedVersion' => 1, 'archived' => true])->assertConflict();
            $this->patchJson('/applications/'.$f['id'].'/trash', ['expectedVersion' => 1, 'trashed' => true, 'confirmed' => true])->assertConflict();
        };
        app()->instance(SubmittedMaterialVerifier::class, new class($probe) extends SubmittedMaterialVerifier
        {
            public function __construct(private \Closure $probe) {}

            public function verify(string $owner, array $files): void
            {
                ($this->probe)();
                parent::verify($owner, $files);
            }
        });
        $this->postJson($f['old'].'/captures', ['operationId' => (string) Uuid::uuid7(), 'captureReview' => $review, 'confirmedActual' => true])->assertCreated();
        $this->getJson($f['old'])->assertOk()->assertJsonPath('application.resumeId', $f['resume']);
    }

    public function test_saved_preparation_is_preserved_but_old_capture_review_cannot_follow_new_resume(): void
    {
        $f = $this->fixture();
        $pdf = $this->postJson($f['path'].'/pdfs', ['operationId' => (string) Uuid::uuid7()])->assertCreated()->json('rendition.artifactId');
        $input = ['expectedVersion' => 1, 'locale' => 'en', 'resumeMode' => 'generated', 'resumeArtifactId' => $pdf, 'coverLetterKind' => 'text', 'actualCoverLetter' => 'Retain saved preparation', 'supportingArtifactIds' => [],
            'submittedAt' => '2026-12-05T12:00:00Z', 'submittedTimezone' => 'Europe/Berlin', 'channel' => 'manual'];
        $this->postJson($f['old'].'/preparation', $input)->assertOk();
        $review = $this->postJson($f['old'].'/review', [...$input, 'expectedVersion' => 2])->assertOk()->json('review.captureReview');
        $this->patchJson('/applications/'.$f['id'].'/resume', ['expectedVersion' => 2, 'resumeId' => $f['next']])->assertOk();
        $this->postJson($f['new'].'/captures', ['operationId' => (string) Uuid::uuid7(), 'captureReview' => $review, 'confirmedActual' => true])->assertNotFound();
        $this->getJson($f['new'])->assertOk()->assertJsonPath('application.version', 3)->assertJsonPath('application.preparation.actualCoverLetter', 'Retain saved preparation')->assertJsonPath('application.status', 'preparing');
        $this->assertSame(0, DB::table('submission_events')->where('application_id', Uuid::fromString($f['id'])->getBytes())->count());
    }
}
