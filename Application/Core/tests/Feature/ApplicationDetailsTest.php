<?php

namespace Tests\Feature;

use App\Models\User;
use Carbon\CarbonImmutable;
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

    public function test_owner_archives_and_restores_without_changing_details_or_progress(): void
    {
        $f = $this->fixture();
        $id = $this->postJson('/applications', ['operationId' => (string) Uuid::uuid7(), 'company' => 'Archive sample', 'opportunityTitle' => 'Independent role'])->assertCreated()->json('application.id');
        $path = '/applications/'.$id;
        $this->patchJson($path.'/details', $this->details())->assertOk();
        $progress = ['operationId' => (string) Uuid::uuid7(), 'expectedVersion' => 2, 'status' => 'interview', 'confirmed' => true];
        $event = $this->postJson($path.'/progress', $progress)->assertCreated()->json('event');
        $this->patchJson($path.'/archive', ['expectedVersion' => 2, 'archived' => true])->assertConflict();
        $this->patchJson($path.'/archive', ['expectedVersion' => 3, 'archived' => true])->assertOk()->assertJsonPath('application.archived', true)->assertJsonPath('application.version', 4);
        $this->getJson($path.'/details')->assertOk()->assertJsonPath('application.canCapture', false)->assertJsonPath('application.coverLetter', $this->details()['coverLetter']);
        $this->getJson($path.'/progress')->assertOk()->assertJsonPath('application.canChange', false)->assertJsonPath('application.status', 'interview')->assertJsonPath('application.history.items.0', $event);
        $this->getJson('/workspace/applications?view=followups&scope=active')->assertOk()->assertJsonCount(0, 'applications.items');
        $this->getJson('/workspace/applications?view=followups&scope=archived')->assertOk()->assertJsonCount(1, 'applications.items')->assertJsonPath('applications.items.0.id', $id);
        $this->patchJson($path.'/details', $this->details(4))->assertConflict();
        $this->postJson($path.'/progress', [...$progress, 'operationId' => (string) Uuid::uuid7(), 'expectedVersion' => 4])->assertConflict();
        $this->patchJson($path.'/resume', ['expectedVersion' => 4, 'resumeId' => $f['resume']])->assertConflict();
        $this->patchJson($path.'/archive', ['expectedVersion' => 4, 'archived' => true])->assertOk()->assertJsonPath('application.version', 4);
        $this->from($path.'/details')->patch($path.'/archive', ['expectedVersion' => 3, 'archived' => false])->assertRedirect($path.'/details')->assertSessionHasErrors('archive');
        $this->patch($path.'/archive', ['expectedVersion' => 4, 'archived' => false])->assertRedirect($path.'/details')->assertSessionHas('status', 'Application restored.');
        $this->getJson($path.'/details')->assertOk()->assertJsonPath('application.version', 5)->assertJsonPath('application.canCapture', true)->assertJsonPath('application.followUpDate', '2027-03-28');
        $this->getJson('/workspace/applications?view=followups&scope=active')->assertOk()->assertJsonCount(1, 'applications.items')->assertJsonPath('applications.items.0.id', $id);
        $this->getJson($path.'/progress')->assertOk()->assertJsonPath('application.history.items.0', $event);
        foreach (['application.archived', 'application.restored'] as $type) {
            $audit = DB::table('audit_events')->where('actor_id', $f['owner']->id)->where('event_type', $type)->sole();
            $this->assertSame(['application_id' => $id], json_decode($audit->metadata_json, true));
        }
    }

    public function test_reminders_are_owner_scoped_active_and_classified_by_saved_timezone(): void
    {
        $now = CarbonImmutable::parse('2027-03-28T00:30:00Z');
        CarbonImmutable::setTestNow($now);
        try {
            $f = $this->fixture();
            $fixtures = [
                ['Europe/Berlin', '2027-03-27', 'preparing', null, false, 'overdue'],
                ['Europe/Berlin', '2027-03-28', 'preparing', null, false, 'today'],
                ['America/New_York', '2027-03-28', 'interview', null, false, 'upcoming'],
                ['Europe/Berlin', '2027-03-28', 'rejected', null, false, null],
                ['Europe/Berlin', '2027-03-28', 'withdrawn', null, false, null],
                ['Europe/Berlin', '2027-03-28', 'offer', 'accepted', false, null],
                ['Europe/Berlin', '2027-03-28', 'offer', 'declined', false, null],
                ['Europe/Berlin', '2027-03-28', 'interview', null, true, null],
            ];
            $expected = [];
            foreach ($fixtures as [$zone, $date, $status, $outcome, $archived, $state]) {
                $id = $this->postJson($f['base'], [...$f['command'], 'operationId' => (string) Uuid::uuid7()])->assertCreated()->json('application.id');
                $this->patchJson('/applications/'.$id.'/details', [...$this->details(), 'followUpDate' => $date, 'followUpTimezone' => $zone])->assertOk();
                DB::table('applications')->where('id', Uuid::fromString($id)->getBytes())->update(['status' => $status, 'offer_outcome' => $outcome, 'archived_at' => $archived ? $now : null]);
                if ($state === null) {
                    $this->patchJson('/applications/'.$id.'/reminder', ['expectedVersion' => 2, 'confirmed' => true])->assertConflict();
                } else {
                    $expected[$id] = $state;
                }
            }
            $query = '/workspace/applications?view=reminders&scope=archived';
            $rows = $this->getJson($query)->assertOk()->assertJsonCount(3, 'applications.items')->assertJsonPath('applications.filters.scope', 'active')->json('applications.items');
            $this->assertEquals($expected, array_column($rows, 'reminderState', 'id'));
            $this->get('/workspace/applications?view=reminders')->assertInertia(fn ($page) => $page->component('ApplicationIndex')->where('applications.filters.view', 'reminders')->has('applications.items', 3));
            $this->signedIn(User::factory()->create());
            $this->getJson($query)->assertOk()->assertJsonCount(0, 'applications.items');
            $this->patchJson('/applications/'.array_key_first($expected).'/reminder', ['expectedVersion' => 2, 'confirmed' => true])->assertNotFound();
        } finally {
            CarbonImmutable::setTestNow();
        }
    }

    public function test_reminder_completion_preserves_details_and_progress_fences_and_reopens_only_for_new_schedule(): void
    {
        $f = $this->fixture();
        $path = '/applications/'.$f['id'];
        $this->getJson($path.'/details')->assertOk()->assertJsonPath('application.reminderState', null);
        $this->patchJson($path.'/reminder', ['expectedVersion' => 1, 'confirmed' => true])->assertConflict();
        $this->patchJson($f['path'].'/details', $this->details())->assertOk();
        $event = $this->postJson($path.'/progress', ['operationId' => (string) Uuid::uuid7(), 'expectedVersion' => 2, 'status' => 'interview', 'confirmed' => true])->assertCreated()->json('event');
        $this->patchJson($path.'/reminder', ['expectedVersion' => 3, 'confirmed' => false])->assertUnprocessable();
        $this->patchJson($path.'/reminder', ['expectedVersion' => 2, 'confirmed' => true])->assertConflict();
        $this->patchJson($path.'/reminder', ['expectedVersion' => 3, 'confirmed' => true])->assertOk()->assertJsonPath('application.reminderState', 'completed')->assertJsonPath('application.version', 4);
        foreach ([3, 4] as $version) {
            $this->patchJson($path.'/reminder', ['expectedVersion' => $version, 'confirmed' => true])->assertConflict();
        }
        $this->getJson($path.'/details')->assertOk()->assertJsonPath('application.status', 'interview')->assertJsonPath('application.nextAction', $this->details()['nextAction'])->assertJsonPath('application.followUpDate', '2027-03-28');
        $this->getJson($f['path'].'/details')->assertOk()->assertJsonPath('application.reminderState', 'completed');
        $this->getJson($path.'/progress')->assertOk()->assertJsonPath('application.history.items.0', $event);
        $this->getJson('/workspace/applications?view=reminders')->assertOk()->assertJsonCount(0, 'applications.items');
        $this->getJson('/workspace/applications')->assertOk()->assertJsonPath('applications.items.0.reminderState', 'completed');
        $this->patchJson($path.'/details', [...$this->details(4), 'company' => 'Renamed company'])->assertOk();
        $this->getJson($path.'/details')->assertOk()->assertJsonPath('application.reminderState', 'completed');
        $this->patchJson($f['path'].'/details', [...$this->details(5), 'followUpDate' => '2027-04-01'])->assertOk();
        $this->getJson('/workspace/applications?view=reminders')->assertOk()->assertJsonCount(1, 'applications.items');
        $this->assertSame(1, DB::table('audit_events')->where('actor_id', $f['owner']->id)->where('event_type', 'application.reminder_completed')->count());
    }

    public function test_private_application_trash_recovers_saved_details_and_previous_archive_state(): void
    {
        $f = $this->fixture();
        $path = '/applications/'.$f['id'];
        $trash = '/workspace/applications/trash';
        $id = Uuid::fromString($f['id'])->getBytes();
        $this->patchJson($f['path'].'/details', $this->details())->assertOk();
        $this->patchJson($path.'/archive', ['expectedVersion' => 2, 'archived' => true])->assertOk();
        $this->getJson($f['path'].'/details')->assertOk()->assertJsonPath('application.canTrash', true);
        $command = ['expectedVersion' => 3, 'trashed' => true, 'confirmed' => true];
        $this->patchJson($path.'/trash', [...$command, 'confirmed' => false])->assertUnprocessable();
        $this->patchJson($path.'/trash', [...$command, 'expectedVersion' => 2])->assertConflict();
        $this->patchJson($path.'/trash', $command)->assertOk()->assertJsonPath('application.version', 4);
        $this->patchJson($path.'/trash', [...$command, 'expectedVersion' => 4])->assertOk()->assertJsonPath('application.version', 4);
        $this->getJson('/workspace/applications?scope=all')->assertOk()->assertJsonCount(0, 'applications.items');
        $this->getJson($path.'/details')->assertNotFound();
        $this->getJson($path.'/progress')->assertNotFound();
        $this->getJson($f['path'])->assertNotFound();
        $this->patchJson($f['path'].'/details', $this->details(4))->assertNotFound();
        $this->postJson($f['base'], $f['command'])->assertConflict();
        $this->getJson($trash)->assertOk()->assertJsonCount(1, 'trash.items')->assertJsonPath('trash.items.0.id', $f['id'])
            ->assertJsonPath('trash.items.0.archived', true)->assertJsonMissingPath('trash.items.0.coverLetter');
        $this->signedIn(User::factory()->create());
        $this->getJson($trash)->assertOk()->assertJsonCount(0, 'trash.items');
        $restore = ['expectedVersion' => 4, 'trashed' => false, 'confirmed' => true];
        $this->patchJson($path.'/trash', $restore)->assertNotFound();
        $this->signedIn($f['owner']);
        $this->patchJson($path.'/trash', [...$restore, 'expectedVersion' => 3])->assertConflict();
        $this->patch($path.'/trash', $restore)->assertRedirect($trash);
        $this->getJson($trash)->assertOk()->assertJsonCount(0, 'trash.items');
        $this->assertDatabaseHas('applications', ['id' => $id, 'deleted_at' => null, 'version' => 5]);
        $this->getJson($f['path'].'/details')->assertOk()->assertJsonPath('application.canCapture', false)
            ->assertJsonPath('application.coverLetter', $this->details()['coverLetter'])->assertJsonPath('application.followUpDate', '2027-03-28');
        foreach (['application.trashed', 'application.trash_restored'] as $type) {
            $audit = DB::table('audit_events')->where('actor_id', $f['owner']->id)->where('event_type', $type)->sole();
            $this->assertSame(['application_id' => $f['id']], json_decode($audit->metadata_json, true));
        }
    }

    public function test_expired_trash_is_not_recoverable_and_is_not_physically_deleted(): void
    {
        $f = $this->fixture();
        $id = Uuid::fromString($f['id'])->getBytes();
        $path = '/applications/'.$f['id'].'/trash';
        $this->patchJson($path, ['expectedVersion' => 1, 'trashed' => true, 'confirmed' => true])->assertOk();
        $this->freezeTime();
        $cutoff = now('UTC')->subDays(30);
        DB::table('applications')->where('id', $id)->update(['deleted_at' => $cutoff->copy()->addSecond()->format('Y-m-d H:i:s.u')]);
        $this->getJson('/workspace/applications/trash')->assertOk()->assertJsonCount(1, 'trash.items');
        DB::table('applications')->where('id', $id)->update(['deleted_at' => $cutoff->format('Y-m-d H:i:s.u')]);
        $this->getJson('/workspace/applications/trash')->assertOk()->assertJsonCount(0, 'trash.items');
        $this->patchJson($path, ['expectedVersion' => 2, 'trashed' => false, 'confirmed' => true])->assertNotFound();
        $this->assertDatabaseHas('applications', ['id' => $id, 'version' => 2]);
        $this->assertNotNull(DB::table('applications')->where('id', $id)->value('deleted_at'));
    }

    public function test_standalone_trash_requires_current_account_and_rolls_back_on_audit_failure(): void
    {
        $f = $this->fixture();
        $id = $this->postJson('/applications', ['operationId' => (string) Uuid::uuid7(), 'company' => 'Standalone', 'opportunityTitle' => 'Role'])->assertCreated()->json('application.id');
        $path = '/applications/'.$id.'/trash';
        $command = ['expectedVersion' => 1, 'trashed' => true, 'confirmed' => true];
        $fail = true;
        DB::listen(function ($query) use (&$fail) {
            if ($fail && str_starts_with($query->sql, 'insert into `audit_events`') && in_array('application.trashed', $query->bindings, true)) {
                $fail = false;
                throw new \RuntimeException('Synthetic trash audit failure');
            }
        });
        $this->withoutExceptionHandling();
        try {
            $this->patchJson($path, $command);
            $this->fail('Expected audit rollback');
        } catch (\RuntimeException $error) {
            $this->assertSame('Synthetic trash audit failure', $error->getMessage());
        }
        $this->assertDatabaseHas('applications', ['id' => Uuid::fromString($id)->getBytes(), 'version' => 1, 'deleted_at' => null]);
        $this->assertSame(0, DB::table('audit_events')->where('actor_id', $f['owner']->id)->where('event_type', 'application.trashed')->count());
        $this->withExceptionHandling();
        $this->patchJson($path, $command)->assertOk();
        $this->patchJson($path, ['expectedVersion' => 2, 'trashed' => false, 'confirmed' => true])->assertOk();
        $this->getJson('/applications/'.$id.'/details')->assertOk()->assertJsonPath('application.canCapture', true)->assertJsonPath('application.version', 3);
        $f['owner']->increment('session_generation');
        $this->patchJson($path, [...$command, 'expectedVersion' => 3])->assertRedirect('/login');
        $this->assertDatabaseHas('applications', ['id' => Uuid::fromString($id)->getBytes(), 'version' => 3, 'deleted_at' => null]);
    }

    public function test_progress_history_requires_archive_instead_of_trash(): void
    {
        $f = $this->fixture();
        $path = '/applications/'.$f['id'];
        $event = $this->postJson($path.'/progress', ['operationId' => (string) Uuid::uuid7(), 'expectedVersion' => 1, 'status' => 'interview', 'confirmed' => true])->assertCreated()->json('event');
        $this->getJson($path.'/details')->assertOk()->assertJsonPath('application.canTrash', false);
        $this->patchJson($path.'/trash', ['expectedVersion' => 2, 'trashed' => true, 'confirmed' => true])->assertConflict();
        $this->getJson($path.'/progress')->assertOk()->assertJsonPath('application.history.items.0', $event);
    }

    public function test_archive_audit_failure_rolls_back_state_and_version(): void
    {
        $f = $this->fixture();
        $fail = true;
        DB::listen(function ($query) use (&$fail) {
            if ($fail && str_starts_with($query->sql, 'insert into `audit_events`') && in_array('application.archived', $query->bindings, true)) {
                $fail = false;
                throw new \RuntimeException('Synthetic archive audit failure');
            }
        });
        $path = '/applications/'.$f['id'].'/archive';
        $command = ['expectedVersion' => 1, 'archived' => true];
        $this->withoutExceptionHandling();
        try {
            $this->patchJson($path, $command);
            $this->fail('Expected audit rollback');
        } catch (\RuntimeException $error) {
            $this->assertSame('Synthetic archive audit failure', $error->getMessage());
        }
        $this->assertDatabaseHas('applications', ['id' => Uuid::fromString($f['id'])->getBytes(), 'version' => 1, 'archived_at' => null]);
        $this->assertSame(0, DB::table('audit_events')->where('actor_id', $f['owner']->id)->where('event_type', 'application.archived')->count());
        $this->patchJson($path, $command)->assertOk()->assertJsonPath('application.version', 2);
    }

    public function test_archive_rejects_foreign_deleted_revoked_and_invalid_requests(): void
    {
        $f = $this->fixture();
        $path = '/applications/'.$f['id'].'/archive';
        $command = ['expectedVersion' => 1, 'archived' => true];
        $this->patchJson($path, ['expectedVersion' => 1])->assertUnprocessable();
        $this->patchJson($path, [...$command, 'archived' => 'yes'])->assertUnprocessable();
        $this->patchJson($path, [...$command, 'ownerId' => $f['owner']->getAuthIdentifier()])->assertUnprocessable();
        $this->signedIn(User::factory()->create());
        $this->patchJson($path, $command)->assertNotFound();
        $this->signedIn($f['owner']);
        $row = DB::table('applications')->where('id', Uuid::fromString($f['id'])->getBytes());
        $row->update(['deleted_at' => now()]);
        $this->patchJson($path, $command)->assertNotFound();
        $row->update(['deleted_at' => null]);
        $f['owner']->increment('session_generation');
        $this->patchJson($path, $command)->assertRedirect('/login');
        $this->assertDatabaseHas('applications', ['id' => Uuid::fromString($f['id'])->getBytes(), 'version' => 1, 'archived_at' => null]);
        $this->assertSame(0, DB::table('audit_events')->where('actor_id', $f['owner']->id)->whereIn('event_type', ['application.archived', 'application.restored'])->count());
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
        $this->getJson($f['path'].'/details')->assertOk()->assertJsonPath('application.canTrash', false);
        $this->patchJson('/applications/'.$f['id'].'/trash', ['expectedVersion' => 4, 'trashed' => true, 'confirmed' => true])->assertConflict();
        $archive = '/applications/'.$f['id'].'/archive';
        $this->patchJson($archive, ['expectedVersion' => 4, 'archived' => true])->assertOk()->assertJsonPath('application.version', 5);
        $this->getJson($f['path'].'/details')->assertOk()->assertJsonPath('application.canCapture', false);
        $this->assertSame($original, $this->getJson($path)->assertOk()->json('event'));
        $this->get($path.'/files/'.$pdf)->assertOk()->assertContent($bytes);
        $this->patchJson($archive, ['expectedVersion' => 5, 'archived' => false])->assertOk()->assertJsonPath('application.version', 6);
        $this->assertSame($original, $this->getJson($path)->assertOk()->json('event'));
        $this->get($path.'/files/'.$pdf)->assertOk()->assertContent($bytes);
    }
}
