<?php

namespace Tests\Feature;

use App\Jobs\FinalizeSubmissionReferences;
use App\Models\Artifact;
use App\Models\Profile;
use App\Models\User;
use App\Services\StorageReservations;
use App\Services\SubmittedMaterialVerifier;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Facades\DB;
use Ramsey\Uuid\Uuid;
use Tests\Concerns\AuthenticatesAccounts;
use Tests\Concerns\CreatesRecoveryPublication;
use Tests\Support\PdfFixture;
use Tests\TestCase;

class SubmittedMaterialsTest extends TestCase
{
    use AuthenticatesAccounts, CreatesRecoveryPublication, DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutMiddleware(ThrottleRequests::class);
    }

    private function context(array $f): array
    {
        return $this->postJson('/resumes/'.$f['resume'].'/submission-contexts', ['operationId' => (string) Uuid::uuid7(), 'company' => 'Synthetic Company', 'opportunityTitle' => 'Synthetic Role'])->assertCreated()->json('application');
    }

    private function pdf(?string $body = null): array
    {
        $body ??= PdfFixture::body();
        $ticket = $this->postJson('/account/storage-reservations', ['operationId' => (string) Uuid::uuid7(), 'category' => 'pdf', 'bytes' => strlen($body)])->assertOk()->json('reservation');
        $ticket = $this->call('PUT', '/account/storage-reservations/'.$ticket['id'].'/content', [], [], [], ['CONTENT_TYPE' => 'application/octet-stream', 'HTTP_ACCEPT' => 'application/json', 'CONTENT_LENGTH' => (string) strlen($body)], $body)->assertOk()->json('reservation');

        return $this->postJson('/media/pdfs', ['reservationId' => $ticket['id'], 'expectedVersion' => $ticket['version'], 'name' => 'actual-resume.pdf', 'locale' => 'en'])->assertCreated()->json('artifact');
    }

    public function test_exact_actual_material_capture_is_distinct_from_progress_and_finalizes_once(): void
    {
        $f = $this->recoveryPublication();
        $application = $this->context($f);
        $artifact = $this->pdf();
        $path = '/resumes/'.$f['resume'].'/submission-contexts/'.$application['id'];
        $letter = "  Exact actual cover letter.\nSecond line.\n ";
        $data = ['expectedVersion' => 1, 'locale' => 'en', 'resumeMode' => 'uploaded', 'resumeArtifactId' => $artifact['id'], 'coverLetterKind' => 'text', 'actualCoverLetter' => $letter,
            'supportingArtifactIds' => [], 'submittedAt' => '2026-12-04T12:00:00Z', 'submittedTimezone' => 'Europe/Berlin', 'channel' => 'manual', 'contextNote' => 'Synthetic user-reported actual event.'];
        $review = $this->postJson($path.'/review', $data)->assertOk()->json('review');
        $command = ['operationId' => (string) Uuid::uuid7(), 'captureReview' => $review['captureReview'], 'confirmedActual' => true];
        $capture = $this->postJson($path.'/captures', $command)->assertCreated()->assertJsonPath('capture.state', 'complete')->json('capture');
        $this->postJson($path.'/captures', $command)->assertOk()->assertJsonPath('capture.eventId', $capture['eventId']);
        $event = $this->getJson($path.'/events/'.$capture['eventId'])->assertOk()->assertJsonPath('event.material.actualCoverLetter', $letter)->json('event');
        $this->assertSame(hash('sha256', $letter), $event['material']['coverLetterSha256']);
        $this->assertSame(hash('sha256', PdfFixture::body()), $event['material']['files'][0]['sha256']);
        $this->get($path.'/events/'.$capture['eventId'].'/files/'.$artifact['id'])->assertOk()->assertContent(PdfFixture::body());
        $this->assertDatabaseHas('applications', ['id' => Uuid::fromString($application['id'])->getBytes(), 'status' => 'preparing', 'version' => 2]);
        $this->assertSame(1, DB::table('submission_events')->where('owner_id', $f['owner']->id)->count());
        $this->postJson($path.'/captures/'.$capture['id'].'/reconcile')->assertOk();
        $this->postJson($path.'/captures/'.$capture['id'].'/reconcile')->assertOk();
        $this->assertDatabaseHas('storage_references', ['owner_id' => $f['owner']->id, 'consumer_type' => 'submission', 'consumer_id' => Uuid::fromString($capture['eventId'])->getBytes()]);
        $this->assertSame(0, DB::table('storage_references')->where('owner_id', $f['owner']->id)->where('consumer_type', 'submission_capture')->count());
    }

    private function prepared(): array
    {
        $f = $this->recoveryPublication();
        $app = $this->context($f);
        $artifact = $this->pdf();
        $path = '/resumes/'.$f['resume'].'/submission-contexts/'.$app['id'];
        $input = ['expectedVersion' => 1, 'locale' => 'en', 'resumeMode' => 'uploaded', 'resumeArtifactId' => $artifact['id'], 'coverLetterKind' => 'text', 'actualCoverLetter' => " Exact original letter.\n ",
            'supportingArtifactIds' => [], 'submittedAt' => '2026-12-04T12:00:00+01:00', 'submittedTimezone' => 'Europe/Berlin', 'channel' => 'portal', 'contextNote' => 'User reported, no receipt asserted.'];
        $review = $this->postJson($path.'/review', $input)->assertOk()->json('review.captureReview');

        return [...$f, 'app' => $app, 'artifact' => $artifact, 'path' => $path, 'input' => $input,
            'command' => ['operationId' => (string) Uuid::uuid7(), 'captureReview' => $review, 'confirmedActual' => true]];
    }

    public function test_corrections_and_resubmission_append_and_source_changes_do_not_rewrite_history(): void
    {
        $f = $this->prepared();
        $first = $this->postJson($f['path'].'/captures', $f['command'])->assertCreated()->json('capture.eventId');
        $original = $this->getJson($f['path'].'/events/'.$first)->assertOk()->json('event');
        $input = [...$f['input'], 'expectedVersion' => 2, 'actualCoverLetter' => 'Exact corrected letter.', 'correctsEventId' => $first, 'correctionReason' => 'Correct the recorded letter.'];
        $review = $this->postJson($f['path'].'/review', $input)->assertOk()->json('review.captureReview');
        $second = $this->postJson($f['path'].'/captures', [...$f['command'], 'operationId' => (string) Uuid::uuid7(), 'captureReview' => $review])->assertCreated()->json('capture.eventId');
        $this->getJson($f['path'].'/events/'.$second)->assertOk()->assertJsonPath('event.correctsEventId', $first)->assertJsonPath('event.eventNo', 2)->assertJsonPath('event.material.actualCoverLetter', 'Exact corrected letter.');
        $input = [...$f['input'], 'expectedVersion' => 3, 'coverLetterKind' => 'none'];
        unset($input['actualCoverLetter']);
        $review = $this->postJson($f['path'].'/review', $input)->assertOk()->json('review.captureReview');
        $this->postJson($f['path'].'/captures', [...$f['command'], 'operationId' => (string) Uuid::uuid7(), 'captureReview' => $review])->assertCreated();
        DB::table('applications')->where('owner_id', $f['owner']->id)->update(['company' => 'Changed company', 'cover_letter' => 'Different current preparation']);
        DB::table('resumes')->where('owner_id', $f['owner']->id)->update(['title' => 'Changed source', 'archived_at' => now()]);
        $this->assertSame($original, $this->getJson($f['path'].'/events/'.$first)->assertOk()->json('event'));
        $this->get($f['path'].'/events/'.$first.'/files/'.$f['artifact']['id'])->assertOk()->assertContent(PdfFixture::body());
        $this->assertDatabaseHas('applications', ['owner_id' => $f['owner']->id, 'status' => 'preparing', 'version' => 4]);
    }

    public function test_actual_set_survives_profile_edit_uploaded_replacement_withdrawal_and_source_archive(): void
    {
        $f = $this->prepared();
        $capture = $this->postJson($f['path'].'/captures', $f['command'])->assertCreated()->json('capture');
        $eventId = $capture['eventId'];
        $this->postJson($f['path'].'/captures/'.$capture['id'].'/reconcile')->assertOk();
        $eventPath = $f['path'].'/events/'.$eventId;
        $original = $this->getJson($eventPath)->assertOk()->json('event');
        $draft = '/resumes/'.$f['resume'].'/drafts/en';
        $this->putJson($draft.'/uploaded-pdf', ['expectedVersion' => 2, 'artifactId' => $f['artifact']['id']])->assertOk();
        $replacementBody = PdfFixture::body()."\n";
        $replacement = $this->pdf($replacementBody);
        $this->putJson($draft.'/uploaded-pdf', ['expectedVersion' => 3, 'artifactId' => $replacement['id']])->assertOk();
        $this->get('/media/'.$replacement['id'].'/content')->assertOk()->assertContent($replacementBody);
        $profile = Profile::query()->where('owner_id', $f['owner']->id)->sole();
        $this->patch('/profiles/'.Uuid::fromBytes($profile->id), ['expectedVersion' => $profile->version,
            'entries' => [['id' => (string) Uuid::uuid7(), 'text' => 'Changed current profile after actual submission.']]])->assertRedirect();
        $this->postJson('/resumes/'.$f['resume'].'/publications/'.$f['publication'].'/withdrawal',
            ['operationId' => (string) Uuid::uuid7(), 'expectedLiveVersion' => 1, 'confirmed' => true])->assertOk();
        DB::table('storage_references')->where('owner_id', $f['owner']->id)->where('consumer_type', 'submission')->delete();
        $this->getJson('/media/'.$f['artifact']['id'].'/retirement')->assertOk()->assertJsonPath('outcome', 'held_reference');
        DB::table('resumes')->where('owner_id', $f['owner']->id)->update(['archived_at' => now()]);
        $this->assertSame($original, $this->getJson($eventPath)->assertOk()->json('event'));
        $this->get($eventPath.'/files/'.$f['artifact']['id'])->assertOk()->assertContent(PdfFixture::body());
        $this->postJson($f['path'].'/captures', $f['command'])->assertOk()->assertJsonPath('capture.eventId', $eventId);
        $this->assertSame(1, DB::table('submission_events')->where('owner_id', $f['owner']->id)->count());
        $this->assertDatabaseHas('applications', ['owner_id' => $f['owner']->id, 'status' => 'preparing', 'version' => 2]);
    }

    public function test_confirmation_review_binding_stale_version_and_changed_operation_are_enforced(): void
    {
        $f = $this->prepared();
        $this->postJson($f['path'].'/captures', [...$f['command'], 'confirmedActual' => false])->assertUnprocessable();
        $this->postJson($f['path'].'/captures', [...$f['command'], 'captureReview' => 'forged'])->assertUnprocessable();
        $first = $this->postJson($f['path'].'/captures', $f['command'])->assertCreated()->json('capture.eventId');
        $this->postJson($f['path'].'/captures', [...$f['command'], 'operationId' => (string) Uuid::uuid7()])->assertConflict();
        $review = $this->postJson($f['path'].'/review', [...$f['input'], 'expectedVersion' => 2, 'actualCoverLetter' => 'Changed'])->assertOk()->json('review.captureReview');
        $this->postJson($f['path'].'/captures', [...$f['command'], 'captureReview' => $review])->assertConflict();
        $this->postJson($f['path'].'/captures', $f['command'])->assertOk()->assertJsonPath('capture.eventId', $first);
        $this->assertSame(1, DB::table('submission_events')->where('owner_id', $f['owner']->id)->count());
    }

    public function test_failed_verification_preserves_private_intent_and_never_completes_or_refunds_source(): void
    {
        $f = $this->prepared();
        $before = DB::table('storage_accounts')->where('scope', 'user')->where('subject_key', $f['owner']->getAuthIdentifier())->sole();
        app()->instance(SubmittedMaterialVerifier::class, new class extends SubmittedMaterialVerifier
        {
            public function verify(string $owner, array $files): void
            {
                abort(409, 'Synthetic byte-verification failure.');
            }
        });
        $this->postJson($f['path'].'/captures', $f['command'])->assertConflict();
        $capture = $this->postJson($f['path'].'/captures', $f['command'])->assertOk()->assertJsonPath('capture.state', 'failed')->assertJsonPath('capture.eventId', null)->json('capture');
        $row = DB::table('submission_captures')->where('owner_id', $f['owner']->id)->sole();
        $this->assertSame($f['input']['actualCoverLetter'], json_decode($row->intent_json, true)['input']['actualCoverLetter']);
        $this->assertSame(0, DB::table('submission_events')->where('owner_id', $f['owner']->id)->count());
        $this->postJson($f['path'].'/captures/'.$capture['id'].'/reconcile')->assertOk();
        $this->postJson($f['path'].'/captures/'.$capture['id'].'/reconcile')->assertOk();
        $this->get('/media/'.$f['artifact']['id'].'/content')->assertOk()->assertContent(PdfFixture::body());
        $after = DB::table('storage_accounts')->where('scope', 'user')->where('subject_key', $f['owner']->getAuthIdentifier())->sole();
        $this->assertSame($before->used_bytes, $after->used_bytes);
        $this->assertSame($before->reserved_bytes, $after->reserved_bytes);
        $this->assertDatabaseHas('applications', ['owner_id' => $f['owner']->id, 'version' => 1, 'status' => 'preparing']);
    }

    public function test_owner_cancellation_fences_a_late_read_only_verifier(): void
    {
        $f = $this->prepared();
        $callback = function () use ($f) {
            $capture = DB::table('submission_captures')->where('owner_id', $f['owner']->id)->sole();
            app(StorageReservations::class)->reconcileSubmission($f['owner'], $this->contextFor($f['owner']), $f['resume'], $f['app']['id'], (string) Uuid::fromBytes($capture->id));
        };
        app()->instance(SubmittedMaterialVerifier::class, new class($callback) extends SubmittedMaterialVerifier
        {
            public function __construct(private \Closure $callback) {}

            public function verify(string $owner, array $files): void
            {
                parent::verify($owner, $files);
                ($this->callback)();
            }
        });
        $this->postJson($f['path'].'/captures', $f['command'])->assertConflict();
        $this->assertDatabaseHas('submission_captures', ['owner_id' => $f['owner']->id, 'state' => 'failed', 'event_id' => null]);
        $this->assertSame(0, DB::table('submission_events')->where('owner_id', $f['owner']->id)->count());
    }

    public function test_current_authority_is_rechecked_after_verification(): void
    {
        $f = $this->prepared();
        app()->instance(SubmittedMaterialVerifier::class, new class extends SubmittedMaterialVerifier
        {
            public function verify(string $owner, array $files): void
            {
                parent::verify($owner, $files);
                DB::table('users')->where('id', $owner)->increment('session_generation');
            }
        });
        $this->postJson($f['path'].'/captures', $f['command'])->assertForbidden();
        $this->assertSame(0, DB::table('submission_events')->where('owner_id', $f['owner']->id)->count());
        $this->assertDatabaseHas('submission_captures', ['owner_id' => $f['owner']->id, 'state' => 'failed']);
    }

    public function test_private_history_and_files_deny_another_owner_even_with_direct_ids(): void
    {
        $f = $this->prepared();
        $capture = $this->postJson($f['path'].'/captures', $f['command'])->assertCreated()->json('capture');
        foreach ([User::factory()->create(), User::factory()->administrator()->create()] as $other) {
            $this->signedIn($other, true);
            $this->getJson($f['path'].'/events/'.$capture['eventId'])->assertNotFound();
            $this->getJson($f['path'].'/events/'.$capture['eventId'].'/files/'.$f['artifact']['id'])->assertNotFound();
            $this->postJson($f['path'].'/captures/'.$capture['id'].'/reconcile')->assertNotFound();
            $this->postJson($f['path'].'/captures', $f['command'])->assertNotFound();
        }
    }

    public function test_actual_associations_hold_retirement_even_if_reference_projections_are_lost(): void
    {
        $f = $this->prepared();
        $this->postJson($f['path'].'/captures', $f['command'])->assertCreated();
        $artifact = Artifact::query()->findOrFail(Uuid::fromString($f['artifact']['id'])->getBytes());
        DB::table('storage_references')->where('reservation_id', $artifact->reservation_id)->delete();
        DB::table('storage_reservations')->where('id', $artifact->reservation_id)->update(['state' => 'finalized']);
        $this->getJson('/media/'.$f['artifact']['id'].'/retirement')->assertOk()->assertJsonPath('outcome', 'held_reference');
        $this->deleteJson('/account/storage-reservations/'.Uuid::fromBytes($artifact->reservation_id))->assertConflict();
    }

    public function test_outbox_queue_delivery_and_duplicate_settlement_are_idempotent(): void
    {
        $f = $this->prepared();
        $capture = $this->postJson($f['path'].'/captures', $f['command'])->assertCreated()->json('capture');
        $storage = app(StorageReservations::class);
        $this->assertTrue($storage->dispatchSubmissionOutbox($f['owner'], $capture['id']));
        $this->assertFalse($storage->dispatchSubmissionOutbox($f['owner'], $capture['id']));
        $outbox = DB::table('submission_outbox')->where('owner_id', $f['owner']->id)->sole();
        $job = DB::table('jobs')->where('id', $outbox->last_job_id)->sole();
        $this->assertSame('submissions', $job->queue);
        $this->assertStringNotContainsString('Exact original letter', $job->payload);
        (new FinalizeSubmissionReferences($f['owner']->getAuthIdentifier(), $capture['id']))->handle($storage);
        (new FinalizeSubmissionReferences($f['owner']->getAuthIdentifier(), $capture['id']))->handle($storage);
        $this->assertFalse($storage->dispatchSubmissionOutbox($f['owner'], $capture['id']));
        $this->assertSame(1, DB::table('audit_events')->where('actor_id', $f['owner']->id)->where('event_type', 'submission.references_settled')->count());
        $this->assertSame(0, DB::table('storage_references')->where('owner_id', $f['owner']->id)->where('consumer_type', 'submission_capture')->count());
    }

    public function test_incomplete_preparation_is_recoverable_and_is_not_a_submission_event(): void
    {
        $f = $this->prepared();
        $this->postJson($f['path'].'/preparation', ['expectedVersion' => 1, 'actualCoverLetter' => " Unfinished exact text.\n ", 'supportingArtifactIds' => []])->assertOk();
        $this->getJson($f['path'])->assertOk()->assertJsonPath('application.preparation.actualCoverLetter', " Unfinished exact text.\n ")->assertJsonPath('application.version', 2)->assertJsonPath('application.status', 'preparing');
        $this->assertSame(0, DB::table('submission_events')->where('owner_id', $f['owner']->id)->count());
        $this->postJson($f['path'].'/captures', $f['command'])->assertConflict();
        $this->postJson($f['path'].'/review', ['expectedVersion' => 2])->assertUnprocessable();
    }

    public function test_generated_pdf_provenance_cannot_be_relabelled_as_uploaded_or_another_language(): void
    {
        $f = $this->prepared();
        $generated = $this->postJson('/resumes/'.$f['resume'].'/publications/'.$f['publication'].'/pdfs', ['operationId' => (string) Uuid::uuid7()])->assertCreated()->json('rendition.artifactId');
        $input = [...$f['input'], 'resumeArtifactId' => $generated];
        $this->postJson($f['path'].'/review', $input)->assertUnprocessable();
        $this->postJson($f['path'].'/review', [...$input, 'resumeMode' => 'generated', 'locale' => 'de'])->assertUnprocessable();
        $review = $this->postJson($f['path'].'/review', [...$input, 'resumeMode' => 'generated'])->assertOk()->json('review.captureReview');
        $event = $this->postJson($f['path'].'/captures', [...$f['command'], 'captureReview' => $review])->assertCreated()->json('capture.eventId');
        $this->getJson($f['path'].'/events/'.$event)->assertOk()->assertJsonPath('event.material.resumeMode', 'generated')->assertJsonPath('event.material.files.0.origin.kind', 'generated_publication_pdfs');
    }

    public function test_cover_letter_file_supporting_files_and_private_ranges_preserve_exact_selected_identity(): void
    {
        $f = $this->prepared();
        $letter = $this->pdf();
        $support = $this->pdf();
        $input = [...$f['input'], 'coverLetterKind' => 'file', 'coverLetterArtifactId' => $letter['id'], 'supportingArtifactIds' => [$support['id']]];
        unset($input['actualCoverLetter']);
        $review = $this->postJson($f['path'].'/review', $input)->assertOk()->json('review.captureReview');
        $event = $this->postJson($f['path'].'/captures', [...$f['command'], 'captureReview' => $review])->assertCreated()->json('capture.eventId');
        $this->getJson($f['path'].'/events/'.$event)->assertOk()->assertJsonPath('event.material.files.1.id', $letter['id'])->assertJsonPath('event.material.files.1.purpose', 'cover_letter')->assertJsonPath('event.material.files.2.id', $support['id']);
        $url = $f['path'].'/events/'.$event.'/files/'.$support['id'];
        $this->get($url, ['Range' => 'bytes=0-9'])->assertStatus(206)->assertContent(substr(PdfFixture::body(), 0, 10))->assertHeader('Cache-Control', 'no-store, private');
        $this->head($url)->assertOk()->assertContent('')->assertHeader('Content-Length', (string) strlen(PdfFixture::body()));
        $unselected = $this->pdf();
        $this->getJson($f['path'].'/events/'.$event.'/files/'.$unselected['id'])->assertNotFound();
    }

    public function test_missing_delivery_is_requeued_and_queue_rollback_does_not_consume_outbox(): void
    {
        $f = $this->prepared();
        $capture = $this->postJson($f['path'].'/captures', $f['command'])->assertCreated()->json('capture');
        $storage = app(StorageReservations::class);
        DB::beginTransaction();
        $this->assertTrue($storage->dispatchSubmissionOutbox($f['owner'], $capture['id']));
        $job = DB::table('submission_outbox')->where('owner_id', $f['owner']->id)->sole()->last_job_id;
        $this->assertDatabaseHas('jobs', ['id' => $job]);
        DB::rollBack();
        $this->assertDatabaseMissing('jobs', ['id' => $job]);
        $this->assertNull(DB::table('submission_outbox')->where('owner_id', $f['owner']->id)->sole()->last_job_id);
        $this->assertTrue($storage->dispatchSubmissionOutbox($f['owner'], $capture['id']));
        $job = DB::table('submission_outbox')->where('owner_id', $f['owner']->id)->sole()->last_job_id;
        DB::table('jobs')->where('id', $job)->delete();
        $this->assertTrue($storage->dispatchSubmissionOutbox($f['owner'], $capture['id']));
        $this->assertNull(DB::table('submission_outbox')->where('owner_id', $f['owner']->id)->sole()->completed_at);
    }

    public function test_material_retired_after_review_records_a_failed_intent_without_a_successful_event(): void
    {
        $f = $this->prepared();
        $this->postJson('/media/'.$f['artifact']['id'].'/retirement', ['expectedVersion' => $f['artifact']['version']])->assertOk();
        $capture = $this->postJson($f['path'].'/captures', $f['command'])->assertCreated()->assertJsonPath('capture.state', 'failed')->json('capture');
        $this->assertSame(0, DB::table('submission_events')->where('owner_id', $f['owner']->id)->count());
        $this->postJson($f['path'].'/captures/'.$capture['id'].'/reconcile')->assertOk();
        $this->postJson($f['path'].'/captures', $f['command'])->assertOk()->assertJsonPath('capture.state', 'failed');
    }

    public function test_revoked_owner_session_cannot_read_history_or_download_material(): void
    {
        $f = $this->prepared();
        $event = $this->postJson($f['path'].'/captures', $f['command'])->assertCreated()->json('capture.eventId');
        DB::table('users')->where('id', $f['owner']->id)->increment('session_generation');
        $this->get($f['path'].'/events/'.$event)->assertRedirect('/login');
        $this->signedIn($f['owner']);
        $this->get($f['path'].'/events/'.$event.'/files/'.$f['artifact']['id'])->assertRedirect('/login');
    }

    public function test_an_unattached_generated_artifact_cannot_be_misreported_as_an_uploaded_resume(): void
    {
        $f = $this->prepared();
        $receipt = app(StorageReservations::class)->beginPublicationPdf($f['owner'], $this->contextFor($f['owner']), $f['resume'], $f['publication'], (string) Uuid::uuid7());
        $body = PdfFixture::body();
        $ticket = $this->call('PUT', '/account/storage-reservations/'.$receipt['reservationId'].'/content', [], [], [], ['CONTENT_TYPE' => 'application/octet-stream', 'HTTP_ACCEPT' => 'application/json', 'CONTENT_LENGTH' => (string) strlen($body)], $body)->assertOk()->json('reservation');
        $artifact = $this->postJson('/media/pdfs', ['reservationId' => $ticket['id'], 'expectedVersion' => $ticket['version'], 'name' => 'unfinished-generated.pdf', 'locale' => 'en'])->assertCreated()->json('artifact.id');
        $this->postJson($f['path'].'/review', [...$f['input'], 'resumeArtifactId' => $artifact])->assertConflict();
        $this->postJson($f['path'].'/review', [...$f['input'], 'resumeArtifactId' => $artifact, 'resumeMode' => 'generated'])->assertConflict();
        $this->assertSame(0, DB::table('submission_events')->where('owner_id', $f['owner']->id)->count());
    }

    public function test_pending_actual_association_protects_bytes_when_projection_markers_are_lost(): void
    {
        $f = $this->prepared();
        $callback = function () use ($f) {
            $artifact = Artifact::query()->findOrFail(Uuid::fromString($f['artifact']['id'])->getBytes());
            DB::table('storage_references')->where('reservation_id', $artifact->reservation_id)->delete();
            DB::table('storage_reservations')->where('id', $artifact->reservation_id)->update(['state' => 'finalized']);
            $result = app(StorageReservations::class)->retireArtifact($f['owner'], $this->contextFor($f['owner']), $f['artifact']['id']);
            $this->assertSame('held_reference', $result['outcome']);
        };
        app()->instance(SubmittedMaterialVerifier::class, new class($callback) extends SubmittedMaterialVerifier
        {
            public function __construct(private \Closure $callback) {}

            public function verify(string $owner, array $files): void
            {
                parent::verify($owner, $files);
                ($this->callback)();
            }
        });
        $this->postJson($f['path'].'/captures', $f['command'])->assertConflict();
        $this->assertSame(0, DB::table('submission_events')->where('owner_id', $f['owner']->id)->count());
        $this->assertSame('held_reference', app(StorageReservations::class)->retireArtifact($f['owner'], $this->contextFor($f['owner']), $f['artifact']['id'])['outcome']);
    }

    public function test_settlement_audit_failure_rolls_back_references_and_keeps_durable_retry_intent(): void
    {
        $f = $this->prepared();
        $capture = $this->postJson($f['path'].'/captures', $f['command'])->assertCreated()->json('capture');
        $inject = true;
        DB::listen(function ($query) use (&$inject) {
            if ($inject && str_starts_with($query->sql, 'insert into `audit_events`') && in_array('submission.references_settled', $query->bindings, true)) {
                $inject = false;
                throw new \RuntimeException('Synthetic settlement audit failure.');
            }
        });
        $storage = app(StorageReservations::class);
        try {
            $storage->finalizeSubmissionOutbox($f['owner'], $capture['id']);
            $this->fail('The injected settlement failure must propagate.');
        } catch (\RuntimeException $error) {
            $this->assertSame('Synthetic settlement audit failure.', $error->getMessage());
        }
        $this->assertNull(DB::table('submission_outbox')->where('owner_id', $f['owner']->id)->sole()->completed_at);
        $this->assertSame(0, DB::table('storage_references')->where('owner_id', $f['owner']->id)->where('consumer_type', 'submission')->count());
        $this->assertSame(1, DB::table('storage_references')->where('owner_id', $f['owner']->id)->where('consumer_type', 'submission_capture')->count());
        $storage->finalizeSubmissionOutbox($f['owner'], $capture['id']);
        $this->assertSame(1, DB::table('submission_events')->where('owner_id', $f['owner']->id)->count());
        $this->assertSame(1, DB::table('audit_events')->where('actor_id', $f['owner']->id)->where('event_type', 'submission.references_settled')->count());
    }
}
