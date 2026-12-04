<?php

namespace Tests\Feature;

use App\Models\Artifact;
use App\Models\User;
use App\Services\PublicationPdfRenderer;
use App\Services\PublishesResumes;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Facades\DB;
use Ramsey\Uuid\Uuid;
use Tests\Concerns\AuthenticatesAccounts;
use Tests\Concerns\CreatesRecoveryPublication;
use Tests\TestCase;

class PublicationWithdrawalTest extends TestCase
{
    use AuthenticatesAccounts, CreatesRecoveryPublication, DatabaseTransactions;

    public function test_withdrawal_denies_viewers_and_retains_exact_actual_material_and_progress(): void
    {
        $this->withoutMiddleware(ThrottleRequests::class);
        $f = $this->recoveryPublication();
        $artifact = $this->postJson($f['path'].'/pdfs', ['operationId' => (string) Uuid::uuid7()])->assertCreated()->json('rendition.artifactId');
        $bytes = $this->get($f['path'].'/media/'.$artifact)->assertOk()->getContent();
        $app = $this->postJson('/resumes/'.$f['resume'].'/submission-contexts', ['operationId' => (string) Uuid::uuid7(), 'company' => 'Synthetic withdrawal company', 'opportunityTitle' => 'Synthetic role'])->assertCreated()->json('application.id');
        $path = '/resumes/'.$f['resume'].'/submission-contexts/'.$app;
        $review = $this->postJson($path.'/review', ['expectedVersion' => 1, 'locale' => 'en', 'resumeMode' => 'generated', 'resumeArtifactId' => $artifact,
            'coverLetterKind' => 'text', 'actualCoverLetter' => " Exact pre-withdrawal material.\n ", 'supportingArtifactIds' => [], 'submittedAt' => '2026-12-04T12:00:00Z', 'submittedTimezone' => 'Europe/Berlin', 'channel' => 'manual'])->assertOk()->json('review.captureReview');
        $event = $this->postJson($path.'/captures', ['operationId' => (string) Uuid::uuid7(), 'captureReview' => $review, 'confirmedActual' => true])->assertCreated()->json('capture.eventId');
        $original = $this->getJson($path.'/events/'.$event)->assertOk()->json('event');
        $password = 'Synthetic withdrawal sharing passphrase!';
        $share = $this->postJson($f['path'].'/shares', ['operationId' => (string) Uuid::uuid7(), 'password' => $password, 'password_confirmation' => $password])->assertCreated()->json('share');
        $this->postJson('/shared/access', ['shareToken' => parse_url($share['url'], PHP_URL_FRAGMENT), 'password' => $password])->assertOk();
        $this->getJson('/shared/view')->assertOk();
        $command = ['operationId' => (string) Uuid::uuid7(), 'expectedLiveVersion' => 1, 'confirmed' => true];
        $this->postJson($f['path'].'/withdrawal', $command)->assertOk()->assertJsonPath('publication.withdrawn', true);
        $this->postJson($f['path'].'/withdrawal', $command)->assertOk();
        $this->getJson('/shared/view')->assertForbidden();
        $this->postJson('/shared/access', ['shareToken' => parse_url($share['url'], PHP_URL_FRAGMENT), 'password' => $password])->assertUnprocessable();
        $this->getJson($f['path'])->assertOk()->assertJsonPath('publication.withdrawn', true);
        $this->get($f['path'].'/media/'.$artifact)->assertOk()->assertContent($bytes);
        DB::table('resumes')->where('owner_id', $f['owner']->id)->update(['archived_at' => now()]);
        $this->assertSame($original, $this->getJson($path.'/events/'.$event)->assertOk()->json('event'));
        $this->get($path.'/events/'.$event.'/files/'.$artifact)->assertOk()->assertContent($bytes);
        $this->assertDatabaseHas('applications', ['owner_id' => $f['owner']->id, 'status' => 'preparing', 'version' => 2]);
        $this->assertSame(1, DB::table('audit_events')->where('actor_id', $f['owner']->id)->where('event_type', 'resume.publication_withdrawn')->count());
    }

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutMiddleware(ThrottleRequests::class);
    }

    public function test_withdrawal_invalidates_old_reviews_and_matching_replay_does_not_rewind_a_new_publication(): void
    {
        $f = $this->recoveryPublication();
        $draft = '/resumes/'.$f['resume'].'/drafts/en';
        $review = $this->getJson($draft.'/publication')->assertOk()->json('candidate.reviewToken');
        $command = ['operationId' => (string) Uuid::uuid7(), 'expectedLiveVersion' => 1, 'confirmed' => true];
        $this->postJson($f['path'].'/withdrawal', [...$command, 'confirmed' => false])->assertUnprocessable();
        $this->postJson($f['path'].'/withdrawal', [...$command, 'expectedLiveVersion' => 2])->assertConflict();
        $this->postJson($f['path'].'/withdrawal', $command)->assertOk();
        $publish = ['operationId' => (string) Uuid::uuid7(), 'reviewToken' => $review, 'confirmed' => true, 'displayName' => 'Synthetic new publication', 'contactMethod' => 'synthetic@fixture.invalid'];
        $this->postJson($draft.'/publications', $publish)->assertConflict();
        $fresh = $this->getJson($draft.'/publication')->assertOk()->assertJsonPath('candidate.liveVersion', 2)->json('candidate.reviewToken');
        $new = $this->postJson($draft.'/publications', [...$publish, 'reviewToken' => $fresh])->assertCreated()->json('publication.id');
        $this->postJson($f['path'].'/withdrawal', $command)->assertOk();
        $this->postJson($f['path'].'/withdrawal', [...$command, 'expectedLiveVersion' => 2])->assertConflict();
        $this->assertDatabaseHas('live_publications', ['owner_id' => $f['owner']->id, 'publication_id' => Uuid::fromString($new)->getBytes(), 'version' => 3]);
        $this->getJson('/resumes/'.$f['resume'].'/publications/'.$new)->assertOk()->assertJsonPath('publication.withdrawn', false);
        $this->assertSame(1, DB::table('audit_events')->where('actor_id', $f['owner']->id)->where('event_type', 'resume.publication_withdrawn')->count());
    }

    public function test_withdrawing_an_older_version_does_not_change_the_current_pointer_or_allow_new_generation_or_shares(): void
    {
        $f = $this->recoveryPublication();
        $draft = '/resumes/'.$f['resume'].'/drafts/en';
        $review = $this->getJson($draft.'/publication')->assertOk()->json('candidate.reviewToken');
        $new = $this->postJson($draft.'/publications', ['operationId' => (string) Uuid::uuid7(), 'reviewToken' => $review, 'confirmed' => true, 'displayName' => 'Synthetic next', 'contactMethod' => 'next@fixture.invalid'])->assertCreated()->json('publication.id');
        $this->postJson($f['path'].'/withdrawal', ['operationId' => (string) Uuid::uuid7(), 'expectedLiveVersion' => 2, 'confirmed' => true])->assertOk();
        $this->assertDatabaseHas('live_publications', ['owner_id' => $f['owner']->id, 'publication_id' => Uuid::fromString($new)->getBytes(), 'version' => 2]);
        $this->postJson($f['path'].'/pdfs', ['operationId' => (string) Uuid::uuid7()])->assertConflict();
        $password = 'Synthetic unavailable share passphrase!';
        $this->postJson($f['path'].'/shares', ['operationId' => (string) Uuid::uuid7(), 'password' => $password, 'password_confirmation' => $password])->assertConflict();
        $this->assertSame(0, DB::table('storage_reservations')->where('owner_id', $f['owner']->id)->count());
    }

    public function test_pdf_in_flight_at_withdrawal_cannot_attach_a_late_result_and_preserves_private_bytes(): void
    {
        $f = $this->recoveryPublication();
        $callback = function () use ($f) {
            app(PublishesResumes::class)->withdraw($f['owner'], $this->contextFor($f['owner']), $f['resume'], $f['publication'], ['operationId' => (string) Uuid::uuid7(), 'expectedLiveVersion' => 1]);
        };
        app()->instance(PublicationPdfRenderer::class, new class($callback) extends PublicationPdfRenderer
        {
            public function __construct(private \Closure $callback) {}

            public function render(array $inputs): string
            {
                $body = parent::render($inputs);
                ($this->callback)();

                return $body;
            }
        });
        $this->postJson($f['path'].'/pdfs', ['operationId' => (string) Uuid::uuid7()])->assertConflict();
        $this->assertDatabaseHas('generated_publication_pdfs', ['owner_id' => $f['owner']->id, 'state' => 'failed', 'artifact_id' => null]);
        $this->assertSame(0, DB::table('publication_artifacts')->where('owner_id', $f['owner']->id)->count());
        $artifact = Artifact::query()->where('owner_id', $f['owner']->id)->sole();
        $body = $this->get('/media/'.Uuid::fromBytes($artifact->id).'/content')->assertOk()->getContent();
        $this->assertStringStartsWith('%PDF-', $body);
        $this->assertSame((int) $artifact->size_bytes, strlen($body));
        $this->assertDatabaseHas('storage_reservations', ['owner_id' => $f['owner']->id, 'state' => 'protected', 'materialized_bytes' => strlen($body)]);
    }

    public function test_withdrawal_denies_other_owners_administrators_and_revoked_owner_sessions(): void
    {
        $f = $this->recoveryPublication();
        $command = ['operationId' => (string) Uuid::uuid7(), 'expectedLiveVersion' => 1, 'confirmed' => true];
        foreach ([User::factory()->create(), User::factory()->administrator()->create()] as $other) {
            $this->signedIn($other, true);
            $this->postJson($f['path'].'/withdrawal', $command)->assertNotFound();
        }
        $this->signedIn($f['owner']);
        DB::table('users')->where('id', $f['owner']->id)->increment('session_generation');
        $this->post($f['path'].'/withdrawal', $command)->assertRedirect('/login');
        $this->assertDatabaseHas('publication_revisions', ['owner_id' => $f['owner']->id, 'withdrawn_at' => null]);
    }

    public function test_withdrawal_audit_failure_rolls_back_state_and_live_version_and_allows_exact_retry(): void
    {
        $f = $this->recoveryPublication();
        $inject = true;
        DB::listen(function ($query) use (&$inject) {
            if ($inject && str_starts_with($query->sql, 'insert into `audit_events`') && in_array('resume.publication_withdrawn', $query->bindings, true)) {
                $inject = false;
                throw new \RuntimeException('Synthetic withdrawal audit failure.');
            }
        });
        $command = ['operationId' => (string) Uuid::uuid7(), 'expectedLiveVersion' => 1, 'confirmed' => true];
        try {
            app(PublishesResumes::class)->withdraw($f['owner'], $this->contextFor($f['owner']), $f['resume'], $f['publication'], $command);
            $this->fail('The audit failure must abort withdrawal.');
        } catch (\RuntimeException $error) {
            $this->assertSame('Synthetic withdrawal audit failure.', $error->getMessage());
        }
        $this->assertDatabaseHas('publication_revisions', ['owner_id' => $f['owner']->id, 'withdrawn_at' => null, 'withdraw_operation_id' => null]);
        $this->assertDatabaseHas('live_publications', ['owner_id' => $f['owner']->id, 'version' => 1]);
        $this->postJson($f['path'].'/withdrawal', $command)->assertOk();
        $this->assertSame(1, DB::table('audit_events')->where('actor_id', $f['owner']->id)->where('event_type', 'resume.publication_withdrawn')->count());
    }
}
