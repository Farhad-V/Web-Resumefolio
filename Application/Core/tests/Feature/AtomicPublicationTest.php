<?php

namespace Tests\Feature;

use App\Models\Artifact;
use App\Models\Profile;
use App\Models\PublicationRevision;
use App\Models\Resume;
use App\Models\User;
use App\Services\StorageCapacity;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia;
use Ramsey\Uuid\Uuid;
use Tests\Concerns\AuthenticatesAccounts;
use Tests\Support\PdfFixture;
use Tests\TestCase;

class AtomicPublicationTest extends TestCase
{
    use AuthenticatesAccounts, DatabaseTransactions;

    private function draft(): array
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
        $profile = Profile::query()->where('owner_id', $owner->id)->sole();
        $this->post('/resumes', ['title' => 'Publication acceptance', 'locale' => 'en', 'expectedSourceVersion' => $profile->version, 'selectedEntryIds' => []])->assertRedirect();
        $id = (string) Uuid::fromBytes(Resume::query()->where('owner_id', $owner->id)->sole()->id);
        $path = '/resumes/'.$id.'/drafts/en';
        $this->patch($path, ['expectedVersion' => 1, 'entries' => [['id' => (string) Uuid::uuid7(), 'text' => 'Synthetic professional experience.']]])->assertRedirect();

        return [$owner, $path, $id];
    }

    private function command(string $path): array
    {
        $candidate = $this->getJson($path.'/publication')->assertOk()->json('candidate');

        return ['operationId' => (string) Uuid::uuid7(), 'reviewToken' => $candidate['reviewToken'], 'confirmed' => true, 'displayName' => 'Synthetic Person', 'contactMethod' => 'demo@fixture.invalid'];
    }

    public function test_confirmed_publication_records_exact_revision_and_replay_does_not_duplicate(): void
    {
        [$owner, $path, $id] = $this->draft();
        $command = $this->command($path);
        $first = $this->postJson($path.'/publications', $command)->assertCreated()->json('publication');
        $this->assertSame(1, $first['revision']);
        $this->assertSame('Synthetic professional experience.', $first['snapshot']['entries'][0]['text']);
        $this->postJson($path.'/publications', $command)->assertOk()->assertJsonPath('publication.id', $first['id']);
        $this->assertDatabaseCount('publication_revisions', 1);
        $this->assertDatabaseCount('live_publications', 1);
        $this->getJson('/resumes/'.$id.'/publications/'.$first['id'])->assertOk()->assertJsonPath('publication.snapshot.displayName', 'Synthetic Person');
    }

    private function upload(): string
    {
        $body = PdfFixture::body();
        $ticket = $this->postJson('/account/storage-reservations', ['operationId' => (string) Uuid::uuid7(), 'category' => 'pdf', 'bytes' => strlen($body)])->assertOk()->json('reservation');
        $ticket = $this->call('PUT', '/account/storage-reservations/'.$ticket['id'].'/content', [], [], [], ['CONTENT_TYPE' => 'application/octet-stream', 'HTTP_ACCEPT' => 'application/json', 'CONTENT_LENGTH' => (string) strlen($body)], $body)->assertOk()->json('reservation');

        return $this->postJson('/media/pdfs', ['reservationId' => $ticket['id'], 'expectedVersion' => $ticket['version'], 'name' => 'retained.pdf', 'locale' => 'en'])->assertCreated()->json('artifact.id');
    }

    public function test_old_text_files_and_youtube_are_retained_after_new_draft_and_publication(): void
    {
        [$owner, $path, $id] = $this->draft();
        $file = $this->upload();
        $link = $this->postJson('/media/youtube', ['url' => 'https://youtu.be/M7lc1UVf-VE', 'name' => 'Synthetic video', 'locale' => 'en'])->assertCreated()->json('link.id');
        $this->patch($path, ['expectedVersion' => 2, 'entries' => [['id' => (string) Uuid::uuid7(), 'text' => '<script>literal content</script>']], 'selectedArtifactIds' => [$file], 'selectedYoutubeIds' => [$link]])->assertRedirect();
        $command = $this->command($path);
        $first = $this->postJson($path.'/publications', $command)->assertCreated()->json('publication');
        $this->assertSame(hash('sha256', PdfFixture::body()), $first['snapshot']['files'][0]['sha256']);
        $this->assertSame('not_generated', $first['snapshot']['generatedPdfState']);
        $this->travel(61)->seconds();
        $this->patch($path, ['expectedVersion' => 3, 'entries' => [['id' => (string) Uuid::uuid7(), 'text' => 'Later text']], 'selectedArtifactIds' => [], 'selectedYoutubeIds' => []])->assertRedirect();
        $second = $this->postJson($path.'/publications', $this->command($path))->assertCreated()->json('publication');
        $this->assertSame(2, $second['revision']);
        $this->postJson($path.'/publications', $command)->assertOk()->assertJsonPath('publication.id', $first['id']);
        $this->assertDatabaseHas('live_publications', ['publication_id' => Uuid::fromString($second['id'])->getBytes()]);
        $this->getJson('/resumes/'.$id.'/publications/'.$first['id'])->assertOk()->assertJsonPath('publication.snapshot.entries.0.text', '<script>literal content</script>')->assertJsonPath('publication.snapshot.youtube.0.name', 'Synthetic video');
        DB::table('storage_references')->where('consumer_type', 'publication')->delete();
        $this->postJson('/media/'.$file.'/retirement', ['expectedVersion' => 2])->assertConflict();
        $this->postJson('/media/youtube/'.$link.'/retirement', ['expectedVersion' => 1])->assertConflict();
        $content = '/resumes/'.$id.'/publications/'.$first['id'].'/media/'.$file;
        $this->get($content)->assertOk()->assertContent(PdfFixture::body())->assertHeader('Cache-Control', 'no-store, private');
        $this->head($content)->assertOk()->assertContent('');
        $this->get($content, ['Range' => 'bytes=0-4'])->assertStatus(206)->assertContent('%PDF-');
    }

    public function test_stale_review_and_changed_operation_inputs_do_not_mutate(): void
    {
        [$owner, $path] = $this->draft();
        $old = $this->command($path);
        $this->putJson($path.'/pdf-downloads', ['expectedVersion' => 1, 'expectedDraftVersion' => 2, 'mode' => 'both'])->assertOk();
        $this->postJson($path.'/publications', $old)->assertConflict();
        $fresh = $this->command($path);
        $this->postJson($path.'/publications', $fresh)->assertCreated()->assertJsonPath('publication.snapshot.downloadMode', 'both')->assertJsonPath('publication.snapshot.uploadedPdfState', 'missing');
        $this->postJson($path.'/publications', [...$fresh, 'displayName' => 'Changed name'])->assertConflict();
        $this->postJson($path.'/publications', [...$fresh, 'operationId' => (string) Uuid::uuid7()])->assertConflict();
        $this->assertDatabaseCount('publication_revisions', 1);
        $old = $this->command($path);
        $this->patch($path, ['expectedVersion' => 2, 'entries' => []])->assertRedirect();
        $this->postJson($path.'/publications', $old)->assertConflict();
    }

    public function test_failure_after_pointer_write_rolls_back_revision_references_pointer_and_audit(): void
    {
        [$owner, $path] = $this->draft();
        $first = $this->postJson($path.'/publications', $this->command($path))->assertCreated()->json('publication');
        $file = $this->upload();
        $this->patch($path, ['expectedVersion' => 2, 'entries' => [['id' => (string) Uuid::uuid7(), 'text' => 'Next saved selection']], 'selectedArtifactIds' => [$file]])->assertRedirect();
        $command = $this->command($path);
        $fail = true;
        DB::listen(function ($query) use (&$fail) {
            if ($fail && str_starts_with($query->sql, 'update `live_publications`')) {
                $fail = false;
                throw new \RuntimeException('Synthetic interrupted publication commit.');
            }
        });
        $this->withoutExceptionHandling();
        try {
            $this->postJson($path.'/publications', $command);
            $this->fail('Expected publication interruption.');
        } catch (\RuntimeException $exception) {
            $this->assertSame('Synthetic interrupted publication commit.', $exception->getMessage());
        }
        $this->assertDatabaseCount('publication_revisions', 1);
        $this->assertDatabaseCount('publication_artifacts', 0);
        $this->assertDatabaseMissing('storage_references', ['consumer_type' => 'publication']);
        $this->assertDatabaseHas('live_publications', ['publication_id' => Uuid::fromString($first['id'])->getBytes(), 'version' => 1]);
        $this->assertSame(1, DB::table('audit_events')->where('event_type', 'resume.publication_created')->count());
        $this->postJson($path.'/publications', $command)->assertCreated()->assertJsonPath('publication.revision', 2);
    }

    public function test_minimum_content_confirmation_and_authority_guards(): void
    {
        [$owner, $path, $id] = $this->draft();
        $command = $this->command($path);
        foreach ([['confirmed' => false], ['displayName' => ' '], ['contactMethod' => ' '], ['extra' => 'not allowed']] as $change) {
            $this->postJson($path.'/publications', [...$command, ...$change])->assertUnprocessable();
        }
        foreach ([User::factory()->create(), User::factory()->administrator()->create()] as $other) {
            $this->signedIn($other, $other->is_admin)->getJson($path.'/publication')->assertNotFound();
            $this->postJson($path.'/publications', $command)->assertNotFound();
        }
        $this->signedIn($owner);
        $this->getJson(substr($path, 0, -2).'de/publication')->assertNotFound();
        $this->patch($path, ['expectedVersion' => 2, 'entries' => []])->assertRedirect();
        $this->postJson($path.'/publications', $this->command($path))->assertUnprocessable();
        DB::table('users')->where('id', $owner->id)->update(['session_generation' => 2]);
        $this->postJson($path.'/publications', $command)->assertRedirect('/login');
        $this->assertDatabaseCount('publication_revisions', 0);
    }

    public function test_changed_file_bytes_and_foreign_history_cannot_be_accepted(): void
    {
        [$owner, $path, $id] = $this->draft();
        $file = $this->upload();
        $this->patch($path, ['expectedVersion' => 2, 'entries' => [['id' => (string) Uuid::uuid7(), 'text' => 'Selected evidence']], 'selectedArtifactIds' => [$file]])->assertRedirect();
        $command = $this->command($path);
        $first = $this->postJson($path.'/publications', $command)->assertCreated()->json('publication');
        $this->signedIn(User::factory()->create())->getJson('/resumes/'.$id.'/publications/'.$first['id'])->assertNotFound();
        $this->get('/resumes/'.$id.'/publications/'.$first['id'].'/media/'.$file)->assertNotFound();
        $this->signedIn($owner);
        $command = $this->command($path);
        $artifact = Artifact::query()->findOrFail(Uuid::fromString($file)->getBytes());
        Storage::disk('local')->put($artifact->storage_key, 'changed');
        $this->postJson($path.'/publications', $command)->assertConflict();
        $this->assertDatabaseCount('publication_revisions', 1);
    }

    public function test_uploaded_pdf_is_captured_but_draft_generation_is_not_relabelled(): void
    {
        [$owner, $path] = $this->draft();
        $file = $this->upload();
        $this->putJson($path.'/uploaded-pdf', ['expectedVersion' => 2, 'artifactId' => $file])->assertOk();
        $this->travel(61)->seconds();
        $this->postJson($path.'/pdfs', ['expectedVersion' => 3, 'operationId' => (string) Uuid::uuid7()])->assertCreated();
        $this->putJson($path.'/pdf-downloads', ['expectedVersion' => 1, 'expectedDraftVersion' => 3, 'mode' => 'both'])->assertOk();
        $this->postJson($path.'/publications', $this->command($path))->assertCreated()->assertJsonPath('publication.snapshot.uploadedPdfState', 'available')
            ->assertJsonPath('publication.snapshot.files.0.id', $file)->assertJsonPath('publication.snapshot.files.0.purpose', 'uploaded_pdf')->assertJsonPath('publication.snapshot.generatedPdfState', 'not_generated');
        $this->assertDatabaseMissing('publication_artifacts', ['purpose' => 'generated_pdf']);
        $this->assertDatabaseCount('storage_reservations', 2);
    }

    public function test_other_language_publication_does_not_invalidate_review_or_mix_live_pointers(): void
    {
        [$owner, $path, $id] = $this->draft();
        $english = $this->command($path);
        $dePath = substr($path, 0, -2).'de';
        $this->post('/resumes/'.$id.'/drafts', ['locale' => 'de', 'expectedSourceVersion' => 1, 'selectedEntryIds' => []])->assertRedirect();
        $this->patch($dePath, ['expectedVersion' => 1, 'entries' => [['id' => (string) Uuid::uuid7(), 'text' => 'Synthetische Berufserfahrung in München.']]])->assertRedirect();
        $this->postJson($dePath.'/publications', $this->command($dePath))->assertCreated()->assertJsonPath('publication.locale', 'de')->assertJsonPath('publication.revision', 1);
        $this->postJson($path.'/publications', $english)->assertCreated()->assertJsonPath('publication.locale', 'en')->assertJsonPath('publication.revision', 1)
            ->assertJsonPath('publication.snapshot.entries.0.text', 'Synthetic professional experience.');
        $this->assertDatabaseCount('live_publications', 2);
    }

    public function test_normal_form_confirmation_and_stale_review_redirect_preserve_history(): void
    {
        [$owner, $path, $id] = $this->draft();
        $command = $this->command($path);
        $this->post($path.'/publications', $command)->assertRedirect('/resumes/'.$id.'/publications/'.Uuid::fromBytes(PublicationRevision::query()->sole()->id))->assertSessionHas('status');
        $this->post($path.'/publications', [...$command, 'operationId' => (string) Uuid::uuid7()])->assertRedirect($path.'/publication')->assertSessionHasErrors('publication');
        $this->get($path.'/publication')->assertInertia(fn (AssertableInertia $page) => $page->component('PublicationReview')->has('candidate.history', 1)->etc());
        $this->assertDatabaseCount('publication_revisions', 1);
    }
}
