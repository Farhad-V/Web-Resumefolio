<?php

namespace Tests\Feature;

use App\Models\Resume;
use App\Models\User;
use App\Services\StorageCapacity;
use App\Services\TrashReclamation;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;
use Ramsey\Uuid\Uuid;
use Tests\Concerns\AuthenticatesAccounts;
use Tests\Concerns\CreatesRecoveryPublication;
use Tests\Support\PdfFixture;
use Tests\TestCase;

class TrashReclamationTest extends TestCase
{
    use AuthenticatesAccounts, CreatesRecoveryPublication, DatabaseTransactions;

    private function application(User $owner): array
    {
        $command = ['operationId' => (string) Uuid::uuid7(), 'company' => 'Private employer', 'opportunityTitle' => 'Private opportunity'];
        $id = $this->signedIn($owner)->postJson('/applications', $command)->assertCreated()->json('application.id');

        return [$id, $command];
    }

    private function expire(string $table, string $binaryId, int $seconds = 0): void
    {
        DB::table($table)->where('id', $binaryId)->update(['deleted_at' => now('UTC')->subDays(30)->addSeconds($seconds)->format('Y-m-d H:i:s.u')]);
    }

    private function inspect(User $owner, string $kind, string $id, bool $apply = false, ?int $version = null): string
    {
        return app(TrashReclamation::class)->inspect($owner, $kind, $id, $apply, $version, 'GH-24-test')['outcome'];
    }

    public function test_application_reclamation_obeys_boundary_version_and_owner_and_preserves_creation_receipt(): void
    {
        $owner = User::factory()->create();
        [$id, $command] = $this->application($owner);
        $bytes = Uuid::fromString($id)->getBytes();
        $path = '/applications/'.$id;
        $this->patchJson($path.'/details', ['expectedVersion' => 1, 'company' => 'Private employer', 'opportunityTitle' => 'Private opportunity',
            'opportunityUrl' => 'https://example.invalid/job', 'coverLetter' => 'Confidential draft text', 'nextAction' => 'Private reminder',
            'followUpDate' => '2027-03-28', 'followUpTimezone' => 'Europe/Berlin'])->assertOk();
        $this->patchJson($path.'/reminder', ['expectedVersion' => 2, 'confirmed' => true])->assertOk();
        $this->patchJson($path.'/trash', ['expectedVersion' => 3, 'trashed' => true, 'confirmed' => true])->assertOk();
        $this->freezeTime();
        $this->expire('applications', $bytes, 1);
        $this->assertSame('held_not_due', $this->inspect($owner, 'application', $id, true, 4));
        $this->expire('applications', $bytes);
        $arguments = ['owner' => (string) Uuid::fromBytes($owner->id), 'kind' => 'application', 'resource' => $id,
            '--environment' => 'testing', '--database' => 'resumefolio_core_test', '--review' => 'GH-24-test'];
        $this->artisan('trash:reclaim', [...$arguments, '--database' => 'production'])->assertFailed();
        $this->artisan('trash:reclaim', [...$arguments, '--apply' => true])->assertFailed();
        $this->artisan('trash:reclaim', [...$arguments, 'resource' => null, '--apply' => true, '--expected-version' => '4'])->assertFailed();
        $this->artisan('trash:reclaim', $arguments)->assertSuccessful();
        $this->assertSame('eligible', $this->inspect($owner, 'application', $id));
        $this->assertSame([['id' => $id, 'version' => 4]], app(TrashReclamation::class)->candidates($owner, 'application', 20));
        $other = User::factory()->administrator()->create();
        $this->assertSame([], app(TrashReclamation::class)->candidates($other, 'application', 20));
        $this->artisan('trash:reclaim', [...$arguments, 'owner' => (string) Uuid::fromBytes($other->id), '--apply' => true, '--expected-version' => '4'])->assertFailed();
        $this->assertSame('stale', $this->inspect($owner, 'application', $id, true, 3));
        $this->assertDatabaseHas('applications', ['id' => $bytes, 'cover_letter' => 'Confidential draft text', 'trash_reclaimed_at' => null]);
        $this->artisan('trash:reclaim', [...$arguments, '--apply' => true, '--expected-version' => '4'])->assertSuccessful();
        $row = DB::table('applications')->where('id', $bytes)->sole();
        $this->assertNotNull($row->trash_reclaimed_at);
        $this->assertNotNull($row->deleted_at);
        $this->assertSame(4, (int) $row->version);
        $this->assertSame(Uuid::fromString($command['operationId'])->getBytes(), $row->operation_id);
        foreach (['company', 'opportunity_title', 'cover_letter'] as $column) {
            $this->assertSame('', $row->$column);
        }
        foreach (['resume_id', 'opportunity_url', 'next_action', 'follow_up_date', 'follow_up_timezone', 'follow_up_completed_at', 'material_preparation_json'] as $column) {
            $this->assertNull($row->$column);
        }
        $this->assertSame(str_repeat("\0", 32), $row->command_sha256);
        $this->assertSame('reclaimed', $this->inspect($owner, 'application', $id, true, 4));
        $audit = DB::table('audit_events')->where('resource_id', $bytes)->where('event_type', 'trash.content_reclaimed')->sole();
        $this->assertNull($audit->actor_id);
        $this->assertEquals(['review' => 'GH-24-test', 'kind' => 'application', 'version' => 4], json_decode($audit->metadata_json, true));
        $this->assertSame([], app(TrashReclamation::class)->candidates($owner, 'application', 20));
        $this->signedIn($owner)->getJson($path.'/details')->assertNotFound();
        $this->patchJson($path.'/trash', ['expectedVersion' => 4, 'trashed' => false, 'confirmed' => true])->assertNotFound();
        $this->postJson('/applications', $command)->assertConflict();
    }

    public function test_reclaimed_application_cannot_reappear_after_clock_rollback(): void
    {
        $owner = User::factory()->create();
        [$id] = $this->application($owner);
        $bytes = Uuid::fromString($id)->getBytes();
        $path = '/applications/'.$id.'/trash';
        $this->patchJson($path, ['expectedVersion' => 1, 'trashed' => true, 'confirmed' => true])->assertOk();
        $this->freezeTime();
        $this->expire('applications', $bytes);
        $this->assertSame('reclaimed', $this->inspect($owner, 'application', $id, true, 2));
        $reclaimed = DB::table('applications')->where('id', $bytes)->sole();
        $this->assertNotNull($reclaimed->trash_reclaimed_at);

        $this->travelTo(now()->subSecond());
        $this->signedIn($owner)->getJson('/workspace/applications/trash')->assertOk()->assertJsonCount(0, 'trash.items');
        $this->patchJson($path, ['expectedVersion' => 2, 'trashed' => false, 'confirmed' => true])->assertNotFound();
        $this->patchJson($path, ['expectedVersion' => 2, 'trashed' => true, 'confirmed' => true])->assertNotFound();
        $this->getJson('/applications/'.$id.'/details')->assertNotFound();
        $this->assertEquals($reclaimed, DB::table('applications')->where('id', $bytes)->sole());
    }

    public function test_reclaimed_draft_cannot_reappear_after_clock_rollback(): void
    {
        $owner = User::factory()->create();
        $this->signedIn($owner)->post('/resumes', ['title' => 'Private resume', 'locale' => 'en', 'expectedSourceVersion' => 1, 'selectedEntryIds' => []])->assertRedirect();
        $resume = (string) Uuid::fromBytes(Resume::query()->where('owner_id', $owner->id)->sole()->id);
        $path = '/resumes/'.$resume.'/drafts/en';
        $this->patchJson($path.'/trash', ['expectedVersion' => 1, 'trashed' => true, 'confirmed' => true])->assertOk();
        $draft = DB::table('resume_drafts')->where('owner_id', $owner->id)->sole();
        $this->freezeTime();
        $this->expire('resume_drafts', $draft->id);
        $this->assertSame('reclaimed', $this->inspect($owner, 'draft', (string) Uuid::fromBytes($draft->id), true, 2));
        $reclaimed = DB::table('resume_drafts')->where('id', $draft->id)->sole();
        $this->assertNotNull($reclaimed->trash_reclaimed_at);

        $this->travelTo(now()->subSecond());
        $this->signedIn($owner)->getJson('/workspace/resumes/trash')->assertOk()->assertJsonCount(0, 'trash.items');
        $this->patchJson($path.'/trash', ['expectedVersion' => 2, 'trashed' => false, 'confirmed' => true])->assertNotFound();
        $this->patchJson($path.'/trash', ['expectedVersion' => 2, 'trashed' => true, 'confirmed' => true])->assertNotFound();
        $this->get($path)->assertNotFound();
        $this->assertEquals($reclaimed, DB::table('resume_drafts')->where('id', $draft->id)->sole());
    }

    public function test_progress_and_publication_history_hold_even_an_expired_record(): void
    {
        $f = $this->recoveryPublication();
        $owner = $f['owner'];
        [$id] = $this->application($owner);
        $bytes = Uuid::fromString($id)->getBytes();
        $this->postJson('/applications/'.$id.'/progress', ['operationId' => (string) Uuid::uuid7(), 'expectedVersion' => 1, 'status' => 'interview', 'confirmed' => true])->assertCreated();
        $this->freezeTime();
        // Simulate older/inconsistent trash flags; the operator rechecks history.
        $this->expire('applications', $bytes);
        $this->assertSame('held_reference', $this->inspect($owner, 'application', $id, true, 2));
        $this->assertDatabaseHas('applications', ['id' => $bytes, 'company' => 'Private employer', 'trash_reclaimed_at' => null]);
        $draft = DB::table('resume_drafts')->where('owner_id', $owner->id)->sole();
        $this->expire('resume_drafts', $draft->id);
        $this->assertSame('held_reference', $this->inspect($owner, 'draft', (string) Uuid::fromBytes($draft->id), true, (int) $draft->version));
        $this->assertDatabaseHas('publication_revisions', ['id' => Uuid::fromString($f['publication'])->getBytes()]);
        $this->assertDatabaseHas('resume_drafts', ['id' => $draft->id, 'trash_reclaimed_at' => null]);
    }

    public function test_uploaded_pdf_receipt_keeps_expired_draft_and_original_pdf(): void
    {
        Storage::fake('local');
        app()->instance(StorageCapacity::class, new class extends StorageCapacity
        {
            public function snapshot(): array
            {
                return ['free' => 80 * 1024 ** 3, 'total' => 100 * 1024 ** 3];
            }
        });
        $owner = User::factory()->create();
        $this->signedIn($owner)->post('/resumes', ['title' => 'PDF history', 'locale' => 'en', 'expectedSourceVersion' => 1, 'selectedEntryIds' => []])->assertRedirect();
        $resume = (string) Uuid::fromBytes(Resume::query()->where('owner_id', $owner->id)->sole()->id);
        $path = '/resumes/'.$resume.'/drafts/en';
        $body = PdfFixture::body();
        $ticket = $this->postJson('/account/storage-reservations', ['operationId' => (string) Uuid::uuid7(), 'category' => 'pdf', 'bytes' => strlen($body)])->assertOk()->json('reservation');
        $ticket = $this->call('PUT', '/account/storage-reservations/'.$ticket['id'].'/content', [], [], [], ['CONTENT_TYPE' => 'application/octet-stream', 'HTTP_ACCEPT' => 'application/json', 'CONTENT_LENGTH' => (string) strlen($body)], $body)->assertOk()->json('reservation');
        $file = $this->postJson('/media/pdfs', ['reservationId' => $ticket['id'], 'expectedVersion' => $ticket['version'], 'name' => 'resume.pdf', 'locale' => 'en'])->assertCreated()->json('artifact.id');
        $this->putJson($path.'/uploaded-pdf', ['expectedVersion' => 1, 'artifactId' => $file])->assertOk();
        $this->patchJson($path.'/trash', ['expectedVersion' => 2, 'trashed' => true, 'confirmed' => true])->assertOk();
        $draft = DB::table('resume_drafts')->where('owner_id', $owner->id)->sole();
        $this->freezeTime();
        $this->expire('resume_drafts', $draft->id);
        $this->assertSame('held_reference', $this->inspect($owner, 'draft', (string) Uuid::fromBytes($draft->id), true, 3));
        $this->assertDatabaseHas('resume_drafts', ['id' => $draft->id, 'trash_reclaimed_at' => null]);
        $this->assertDatabaseHas('uploaded_draft_pdfs', ['draft_id' => $draft->id, 'artifact_id' => Uuid::fromString($file)->getBytes()]);
        $this->get('/media/'.$file.'/content')->assertOk()->assertContent($body);
    }

    public function test_reclaim_one_language_detaches_only_matching_selections_and_retains_library_bytes(): void
    {
        Storage::fake('local');
        app()->instance(StorageCapacity::class, new class extends StorageCapacity
        {
            public function snapshot(): array
            {
                return ['free' => 80 * 1024 ** 3, 'total' => 100 * 1024 ** 3];
            }
        });
        $owner = User::factory()->create();
        $this->signedIn($owner);
        $body = 'Shared private library text';
        $ticket = $this->postJson('/account/storage-reservations', ['operationId' => (string) Uuid::uuid7(), 'category' => 'text', 'bytes' => strlen($body)])->assertOk()->json('reservation');
        $ticket = $this->call('PUT', '/account/storage-reservations/'.$ticket['id'].'/content', [], [], [], ['CONTENT_TYPE' => 'application/octet-stream', 'HTTP_ACCEPT' => 'application/json', 'CONTENT_LENGTH' => (string) strlen($body)], $body)->assertOk()->json('reservation');
        $file = $this->postJson('/media/text', ['reservationId' => $ticket['id'], 'expectedVersion' => $ticket['version'], 'name' => 'Notes.txt', 'locale' => null])->assertCreated()->json('artifact.id');
        $this->post('/resumes', ['title' => 'Two languages', 'locale' => 'en', 'expectedSourceVersion' => 1, 'selectedEntryIds' => []])->assertRedirect();
        $resume = (string) Uuid::fromBytes(Resume::query()->where('owner_id', $owner->id)->sole()->id);
        $this->post('/resumes/'.$resume.'/drafts', ['locale' => 'de', 'expectedSourceVersion' => 1, 'selectedEntryIds' => []])->assertRedirect();
        foreach (['en', 'de'] as $locale) {
            $this->patch('/resumes/'.$resume.'/drafts/'.$locale, ['expectedVersion' => 1, 'entries' => [['id' => (string) Uuid::uuid7(), 'text' => 'Private '.$locale]], 'selectedArtifactIds' => [$file]])->assertRedirect();
        }
        $draft = DB::table('resume_drafts')->where('owner_id', $owner->id)->where('locale', 'en')->sole();
        $sibling = DB::table('resume_drafts')->where('owner_id', $owner->id)->where('locale', 'de')->sole();
        $id = (string) Uuid::fromBytes($draft->id);
        $this->patchJson('/resumes/'.$resume.'/drafts/en/trash', ['expectedVersion' => 2, 'trashed' => true, 'confirmed' => true])->assertOk();
        $this->freezeTime();
        $this->expire('resume_drafts', $draft->id);
        $reference = DB::table('storage_references')->where('consumer_type', 'draft')->where('consumer_id', $draft->id)->sole();
        DB::table('storage_references')->where('consumer_type', 'draft')->where('consumer_id', $draft->id)->delete();
        $this->assertSame('held_inconsistent', $this->inspect($owner, 'draft', $id, true, 3));
        DB::table('storage_references')->insert((array) $reference);
        $this->assertSame('eligible', $this->inspect($owner, 'draft', $id));

        // The entire scrub, detached references and audit are one transaction.
        $fail = true;
        DB::listen(function ($query) use (&$fail) {
            if ($fail && str_starts_with($query->sql, 'insert into `audit_events`') && in_array('trash.content_reclaimed', $query->bindings, true)) {
                $fail = false;
                throw new \RuntimeException('Synthetic reclaim audit failure');
            }
        });
        try {
            $this->inspect($owner, 'draft', $id, true, 3);
            $this->fail('Expected synthetic audit failure.');
        } catch (\RuntimeException $error) {
            $this->assertSame('Synthetic reclaim audit failure', $error->getMessage());
        }
        $this->assertDatabaseHas('storage_references', ['consumer_type' => 'draft', 'consumer_id' => $draft->id]);
        $this->assertDatabaseHas('resume_drafts', ['id' => $draft->id, 'trash_reclaimed_at' => null]);
        $this->assertSame('reclaimed', $this->inspect($owner, 'draft', $id, true, 3));
        $reclaimed = DB::table('resume_drafts')->where('id', $draft->id)->sole();
        $this->assertSame(['entries' => [], 'sourceEntries' => []], json_decode($reclaimed->content_json, true));
        $this->assertNull($reclaimed->source_profile_version);
        $this->assertDatabaseMissing('storage_references', ['consumer_type' => 'draft', 'consumer_id' => $draft->id]);
        $this->assertDatabaseHas('storage_references', ['consumer_type' => 'draft', 'consumer_id' => $sibling->id]);
        $this->assertDatabaseHas('resume_artifacts', ['resume_id' => $sibling->resume_id, 'locale' => 'de']);
        $this->assertDatabaseMissing('resume_artifacts', ['resume_id' => $draft->resume_id, 'locale' => 'en']);
        $this->assertSame($sibling->content_json, DB::table('resume_drafts')->where('id', $sibling->id)->sole()->content_json);
        $this->signedIn($owner)->get('/media/'.$file.'/content')->assertOk()->assertContent($body);
        $this->get('/workspace/resumes')->assertInertia(fn (Assert $p) => $p->where('resumes.0.locales', ['de'])->where('resumes.0.retainedLocales', [])->where('resumes.0.reclaimedLocales', ['en']));
        $this->postJson('/resumes/'.$resume.'/drafts', ['locale' => 'en', 'expectedSourceVersion' => 1, 'selectedEntryIds' => []])->assertConflict();
    }
}
