<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\SubmittedMaterialVerifier;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Facades\DB;
use Ramsey\Uuid\Uuid;
use Tests\Concerns\AuthenticatesAccounts;
use Tests\Concerns\CreatesRecoveryPublication;
use Tests\TestCase;

class ApplicationProgressTest extends TestCase
{
    use AuthenticatesAccounts, CreatesRecoveryPublication, DatabaseTransactions;

    private function fixture(): array
    {
        $this->withoutMiddleware(ThrottleRequests::class);
        $f = $this->recoveryPublication();
        $id = $this->postJson('/resumes/'.$f['resume'].'/submission-contexts', ['operationId' => (string) Uuid::uuid7(), 'company' => 'Manual company', 'opportunityTitle' => 'Manual role'])->assertCreated()->json('application.id');

        return [...$f, 'id' => $id, 'progress' => '/applications/'.$id.'/progress', 'app' => '/resumes/'.$f['resume'].'/submission-contexts/'.$id];
    }

    private function command(int $version, string $status): array
    {
        return ['operationId' => (string) Uuid::uuid7(), 'expectedVersion' => $version, 'status' => $status, 'offerOutcome' => null, 'reason' => null, 'effectiveAt' => null, 'confirmed' => true];
    }

    public function test_all_49_pairs_and_deliberate_same_status_append_attributed_history(): void
    {
        $f = $this->fixture();
        $version = 1;
        $states = ['preparing', 'ready', 'submitted', 'interview', 'offer', 'rejected', 'withdrawn'];
        foreach ($states as $from) {
            foreach ($states as $to) {
                $this->postJson($f['progress'], $this->command($version++, $from))->assertCreated();
                $result = $this->postJson($f['progress'], $this->command($version++, $to))->assertCreated()->json('event');
                $this->assertSame($from, $result['fromStatus']);
                $this->assertSame($to, $result['toStatus']);
                $this->assertSame($f['owner']->getAuthIdentifier(), $result['actorId']);
            }
        }
        $this->getJson($f['progress'])->assertOk()->assertJsonPath('application.version', 99)->assertJsonPath('application.status', 'withdrawn')->assertJsonCount(20, 'application.history.items');
        $this->assertSame(98, DB::table('application_progress_events')->where('application_id', Uuid::fromString($f['id'])->getBytes())->count());
        $this->assertSame(0, DB::table('submission_events')->where('owner_id', $f['owner']->id)->count());
    }

    public function test_idempotent_replay_stale_writes_and_offer_exit_preserve_old_outcome_and_time(): void
    {
        $f = $this->fixture();
        $command = [...$this->command(1, 'offer'), 'offerOutcome' => 'accepted', 'effectiveAt' => '2026-03-29T01:30:00+01:00'];
        $first = $this->postJson($f['progress'], $command)->assertCreated()->json('event');
        $this->assertSame('2026-03-29T00:30:00.000000Z', $first['effectiveAt']);
        $this->postJson($f['progress'], $command)->assertOk()->assertJsonPath('event.id', $first['id']);
        $this->postJson($f['progress'], [...$command, 'status' => 'rejected', 'offerOutcome' => null])->assertConflict();
        $this->postJson($f['progress'], $this->command(1, 'ready'))->assertConflict();
        $second = $this->postJson($f['progress'], $this->command(2, 'submitted'))->assertCreated()->json('event');
        $this->assertSame('accepted', $second['fromOfferOutcome']);
        $this->assertNull($second['toOfferOutcome']);
        $this->postJson($f['progress'], $command)->assertOk()->assertJsonPath('event.id', $first['id']);
        $this->getJson($f['progress'])->assertOk()->assertJsonPath('application.status', 'submitted')->assertJsonPath('application.offerOutcome', null)->assertJsonPath('application.materialState', 'incomplete');
        $this->assertDatabaseHas('application_progress_events', ['id' => Uuid::fromString($first['id'])->getBytes(), 'to_offer_outcome' => 'accepted']);
        $this->postJson($f['progress'], [...$this->command(3, 'offer'), 'offerOutcome' => 'declined'])->assertCreated();
        $this->postJson($f['progress'], $this->command(4, 'withdrawn'))->assertCreated()->assertJsonPath('event.fromOfferOutcome', 'declined')->assertJsonPath('event.toOfferOutcome', null);
        $this->patchJson($f['progress'].'/'.$first['id'], ['status' => 'ready'])->assertNotFound();
        $this->deleteJson($f['progress'].'/'.$first['id'])->assertNotFound();
    }

    public function test_invalid_foreign_archived_revoked_and_unconfirmed_commands_have_no_effect(): void
    {
        $f = $this->fixture();
        foreach (['status' => 'automatic', 'confirmed' => false, 'offerOutcome' => 'accepted', 'effectiveAt' => '2026-03-29T01:30:00', 'reason' => str_repeat('x', 2049)] as $key => $value) {
            $this->postJson($f['progress'], [...$this->command(1, 'ready'), $key => $value])->assertUnprocessable();
        }
        $this->postJson($f['progress'], [...$this->command(1, 'ready'), 'actorId' => $f['owner']->getAuthIdentifier()])->assertUnprocessable();
        $this->signedIn(User::factory()->create());
        $this->getJson($f['progress'])->assertNotFound();
        $this->postJson($f['progress'], $this->command(1, 'ready'))->assertNotFound();
        $this->signedIn($f['owner']);
        DB::table('applications')->where('id', Uuid::fromString($f['id'])->getBytes())->update(['archived_at' => now()]);
        $this->postJson($f['progress'], $this->command(1, 'ready'))->assertConflict();
        $f['owner']->increment('session_generation');
        $this->postJson($f['progress'], $this->command(1, 'ready'))->assertRedirect('/login');
        $this->assertSame(0, DB::table('application_progress_events')->where('owner_id', $f['owner']->id)->count());
    }

    public function test_progress_does_not_mutate_actual_material_and_capture_does_not_infer_progress(): void
    {
        $f = $this->fixture();
        $this->postJson($f['progress'], $this->command(1, 'submitted'))->assertCreated();
        $this->getJson($f['progress'])->assertOk()->assertJsonPath('application.materialState', 'incomplete');
        $pdf = $this->postJson($f['path'].'/pdfs', ['operationId' => (string) Uuid::uuid7()])->assertCreated()->json('rendition.artifactId');
        $input = ['expectedVersion' => 2, 'locale' => 'en', 'resumeMode' => 'generated', 'resumeArtifactId' => $pdf, 'coverLetterKind' => 'text', 'actualCoverLetter' => 'Exact submitted letter', 'supportingArtifactIds' => [], 'submittedAt' => '2026-12-05T12:00:00Z', 'submittedTimezone' => 'Europe/Berlin', 'channel' => 'manual'];
        $review = $this->postJson($f['app'].'/review', $input)->assertOk()->json('review.captureReview');
        $capture = $this->postJson($f['app'].'/captures', ['operationId' => (string) Uuid::uuid7(), 'captureReview' => $review, 'confirmedActual' => true])->assertCreated()->json('capture');
        $path = $f['app'].'/events/'.$capture['eventId'];
        $event = $this->getJson($path)->assertOk()->json('event');
        $bytes = $this->get($path.'/files/'.$pdf)->assertOk()->getContent();
        $this->getJson($f['progress'])->assertOk()->assertJsonPath('application.status', 'submitted')->assertJsonPath('application.materialState', 'recorded');
        $this->postJson($f['progress'], [...$this->command(3, 'withdrawn'), 'reason' => 'Manual correction'])->assertCreated();
        $this->assertSame($event, $this->getJson($path)->assertOk()->json('event'));
        $this->get($path.'/files/'.$pdf)->assertOk()->assertContent($bytes);
        $this->assertSame(2, DB::table('application_progress_events')->where('owner_id', $f['owner']->id)->count());
    }

    public function test_audit_failure_rolls_back_status_event_and_receipt_then_same_intent_retries(): void
    {
        $f = $this->fixture();
        $fail = true;
        DB::listen(function ($query) use (&$fail) {
            if ($fail && str_starts_with($query->sql, 'insert into `audit_events`') && in_array('application.progress_recorded', $query->bindings, true)) {
                $fail = false;
                throw new \RuntimeException('Synthetic progress audit failure');
            }
        });
        $command = $this->command(1, 'ready');
        $this->withoutExceptionHandling();
        try {
            $this->postJson($f['progress'], $command);
            $this->fail('Expected audit rollback');
        } catch (\RuntimeException $error) {
            $this->assertSame('Synthetic progress audit failure', $error->getMessage());
        }
        $this->assertDatabaseHas('applications', ['id' => Uuid::fromString($f['id'])->getBytes(), 'version' => 1, 'status' => 'preparing']);
        $this->assertSame(0, DB::table('application_progress_events')->where('owner_id', $f['owner']->id)->count());
        $this->postJson($f['progress'], $command)->assertCreated();
    }

    public function test_application_can_be_prepared_and_marked_submitted_without_a_resume(): void
    {
        $this->withoutMiddleware(ThrottleRequests::class);
        $this->signedIn(User::factory()->create());
        $id = $this->postJson('/applications', ['operationId' => (string) Uuid::uuid7(), 'company' => 'Unlinked company', 'opportunityTitle' => 'Manual role', 'resumeId' => null])->assertCreated()->json('application.id');
        $path = '/applications/'.$id.'/details';
        $this->getJson($path)->assertOk()->assertJsonPath('application.resumeId', null);
        $this->patchJson($path, ['expectedVersion' => 1, 'company' => 'Unlinked company', 'opportunityTitle' => 'Manual role', 'opportunityUrl' => null, 'coverLetter' => 'Authored before choosing resume', 'nextAction' => 'Choose later', 'followUpDate' => '2027-01-02', 'followUpTimezone' => 'Europe/Berlin'])->assertOk();
        $this->postJson('/applications/'.$id.'/progress', $this->command(2, 'submitted'))->assertCreated();
        $this->getJson('/applications/'.$id.'/progress')->assertOk()->assertJsonPath('application.status', 'submitted')->assertJsonPath('application.materialState', 'incomplete');
    }

    public function test_explicit_progress_during_capture_remains_saved_while_stale_capture_is_failed_and_retryable(): void
    {
        $f = $this->fixture();
        $pdf = $this->postJson($f['path'].'/pdfs', ['operationId' => (string) Uuid::uuid7()])->assertCreated()->json('rendition.artifactId');
        $input = ['expectedVersion' => 1, 'locale' => 'en', 'resumeMode' => 'generated', 'resumeArtifactId' => $pdf, 'coverLetterKind' => 'none', 'supportingArtifactIds' => [],
            'submittedAt' => '2026-12-05T12:00:00Z', 'submittedTimezone' => 'Europe/Berlin', 'channel' => 'manual'];
        $review = $this->postJson($f['app'].'/review', $input)->assertOk()->json('review.captureReview');
        $probe = function () use ($f) {
            $this->postJson($f['progress'], $this->command(1, 'submitted'))->assertCreated();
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
        $this->postJson($f['app'].'/captures', ['operationId' => (string) Uuid::uuid7(), 'captureReview' => $review, 'confirmedActual' => true])->assertConflict();
        $this->getJson($f['progress'])->assertOk()->assertJsonPath('application.status', 'submitted')->assertJsonPath('application.materialState', 'incomplete');
        $failed = $this->getJson($f['app'])->assertOk()->assertJsonPath('application.captures.0.state', 'failed')->json('application.captures.0.id');
        $this->postJson($f['app'].'/captures/'.$failed.'/reconcile')->assertOk();
        app()->instance(SubmittedMaterialVerifier::class, new SubmittedMaterialVerifier);
        $review = $this->postJson($f['app'].'/review', [...$input, 'expectedVersion' => 2])->assertOk()->json('review.captureReview');
        $this->postJson($f['app'].'/captures', ['operationId' => (string) Uuid::uuid7(), 'captureReview' => $review, 'confirmedActual' => true])->assertCreated();
        $this->getJson($f['progress'])->assertOk()->assertJsonPath('application.status', 'submitted')->assertJsonPath('application.materialCount', 1);
    }
}
