<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Facades\DB;
use Ramsey\Uuid\Uuid;
use Tests\Concerns\AuthenticatesAccounts;
use Tests\Concerns\CreatesRecoveryPublication;
use Tests\TestCase;

class ApplicationDetailsTest extends TestCase
{
    use AuthenticatesAccounts, CreatesRecoveryPublication, DatabaseTransactions;

    private function fixture(): array
    {
        $this->withoutMiddleware(ThrottleRequests::class);
        $f = $this->recoveryPublication();
        $command = ['operationId' => (string) Uuid::uuid7(), 'company' => 'Original company', 'opportunityTitle' => 'Original role'];
        $base = '/resumes/'.$f['resume'].'/submission-contexts';
        $id = $this->postJson($base, $command)->assertCreated()->json('application.id');

        return [...$f, 'base' => $base, 'id' => $id, 'path' => $base.'/'.$id, 'command' => $command];
    }

    private function details(int $version = 1): array
    {
        return ['expectedVersion' => $version, 'company' => 'Edited company', 'opportunityTitle' => 'Edited role', 'opportunityUrl' => 'https://example.invalid/job?ref=manual',
            'coverLetter' => "  Authored letter.\nSecond line.\n ", 'nextAction' => 'Prepare exact documents', 'followUpDate' => '2027-03-28', 'followUpTimezone' => 'Europe/Berlin'];
    }

    public function test_owner_edits_current_details_without_changing_progress_or_creation_receipt(): void
    {
        $f = $this->fixture();
        $other = $this->postJson($f['base'], [...$f['command'], 'operationId' => (string) Uuid::uuid7(), 'company' => 'Independent company'])->assertCreated()->json('application.id');
        $this->getJson($f['path'].'/details')->assertOk()->assertJsonPath('application.coverLetter', '')->assertJsonPath('application.followUpDate', null);
        $this->patchJson($f['path'].'/details', $this->details())->assertOk()->assertJsonPath('saved', true);
        $this->getJson($f['path'].'/details')->assertOk()->assertJsonPath('application.version', 2)->assertJsonPath('application.coverLetter', $this->details()['coverLetter'])
            ->assertJsonPath('application.followUpDate', '2027-03-28')->assertJsonPath('application.followUpTimezone', 'Europe/Berlin')->assertJsonPath('application.status', 'preparing');
        $this->postJson($f['base'], $f['command'])->assertCreated()->assertJsonPath('application.id', $f['id']);
        $this->getJson($f['path'])->assertOk()->assertJsonPath('application.company', 'Edited company')->assertJsonPath('application.preparation', []);
        $this->assertSame(0, DB::table('submission_events')->where('owner_id', $f['owner']->id)->count());
        $this->patchJson($f['path'].'/details', $this->details())->assertConflict();
        $this->from($f['path'].'/details')->patch($f['path'].'/details', $this->details())->assertRedirect($f['path'].'/details')->assertSessionHasErrors('details');
        $this->getJson($f['base'].'/'.$other.'/details')->assertOk()->assertJsonPath('application.company', 'Independent company')->assertJsonPath('application.version', 1);
        $clear = $this->details(2);
        foreach (['opportunityUrl', 'coverLetter', 'nextAction', 'followUpDate', 'followUpTimezone'] as $key) {
            $clear[$key] = null;
        }
        $this->patchJson($f['path'].'/details', $clear)->assertOk();
        $this->getJson($f['path'].'/details')->assertOk()->assertJsonPath('application.version', 3)->assertJsonPath('application.coverLetter', '')->assertJsonPath('application.followUpDate', null);
    }

    public function test_invalid_fields_and_status_mass_assignment_have_no_effect(): void
    {
        $f = $this->fixture();
        foreach (['company' => ' ', 'opportunityUrl' => 'javascript:alert(1)', 'followUpDate' => '2027-02-29', 'followUpTimezone' => 'Invalid/Zone', 'coverLetter' => str_repeat('x', 100001), 'nextAction' => str_repeat('x', 2049)] as $key => $value) {
            $this->patchJson($f['path'].'/details', [...$this->details(), $key => $value])->assertUnprocessable();
        }
        $this->patchJson($f['path'].'/details', [...$this->details(), 'followUpTimezone' => null])->assertUnprocessable();
        $this->patchJson($f['path'].'/details', [...$this->details(), 'followUpDate' => null])->assertUnprocessable();
        foreach (['status', 'ownerId', 'resumeId', 'offerOutcome'] as $key) {
            $this->patchJson($f['path'].'/details', [...$this->details(), $key => 'submitted'])->assertUnprocessable();
        }
        $this->getJson($f['path'].'/details')->assertOk()->assertJsonPath('application.version', 1)->assertJsonPath('application.company', 'Original company');
    }

    public function test_foreign_archived_and_revoked_contexts_cannot_modify_details(): void
    {
        $f = $this->fixture();
        $this->signedIn(User::factory()->create());
        $this->getJson($f['path'].'/details')->assertNotFound();
        $this->patchJson($f['path'].'/details', $this->details())->assertNotFound();
        $this->signedIn($f['owner']);
        DB::table('applications')->where('id', Uuid::fromString($f['id'])->getBytes())->update(['archived_at' => now()]);
        $this->patchJson($f['path'].'/details', $this->details())->assertConflict();
        $f['owner']->increment('session_generation');
        $this->patchJson($f['path'].'/details', $this->details())->assertRedirect('/login');
        $this->assertDatabaseHas('applications', ['id' => Uuid::fromString($f['id'])->getBytes(), 'version' => 1, 'company' => 'Original company']);
    }

    public function test_detail_edit_invalidates_capture_review_and_preserves_completed_material(): void
    {
        $f = $this->fixture();
        $pdf = $this->postJson('/resumes/'.$f['resume'].'/publications/'.$f['publication'].'/pdfs', ['operationId' => (string) Uuid::uuid7()])->assertCreated()->json('rendition.artifactId');
        $input = ['expectedVersion' => 1, 'locale' => 'en', 'resumeMode' => 'generated', 'resumeArtifactId' => $pdf, 'coverLetterKind' => 'text', 'actualCoverLetter' => 'Exact historical letter',
            'supportingArtifactIds' => [], 'submittedAt' => '2026-12-05T12:00:00Z', 'submittedTimezone' => 'Europe/Berlin', 'channel' => 'manual'];
        $review = $this->postJson($f['path'].'/review', $input)->assertOk()->json('review.captureReview');
        $this->patchJson($f['path'].'/details', $this->details())->assertOk();
        $this->postJson($f['path'].'/captures', ['operationId' => (string) Uuid::uuid7(), 'captureReview' => $review, 'confirmedActual' => true])->assertConflict();
        $review = $this->postJson($f['path'].'/review', [...$input, 'expectedVersion' => 2])->assertOk()->json('review.captureReview');
        $event = $this->postJson($f['path'].'/captures', ['operationId' => (string) Uuid::uuid7(), 'captureReview' => $review, 'confirmedActual' => true])->assertCreated()->json('capture.eventId');
        $path = $f['path'].'/events/'.$event;
        $original = $this->getJson($path)->assertOk()->json('event');
        $bytes = $this->get($path.'/files/'.$pdf)->assertOk()->getContent();
        $this->patchJson($f['path'].'/details', [...$this->details(3), 'company' => 'Later company', 'coverLetter' => 'Later preparation'])->assertOk();
        $this->assertSame($original, $this->getJson($path)->assertOk()->json('event'));
        $this->get($path.'/files/'.$pdf)->assertOk()->assertContent($bytes);
    }
}
