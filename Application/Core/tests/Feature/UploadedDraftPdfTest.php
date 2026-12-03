<?php

namespace Tests\Feature;

use App\Models\Artifact;
use App\Models\Profile;
use App\Models\Resume;
use App\Models\User;
use App\Services\StorageCapacity;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;
use Ramsey\Uuid\Uuid;
use Tests\Concerns\AuthenticatesAccounts;
use Tests\Support\PdfFixture;
use Tests\TestCase;

class UploadedDraftPdfTest extends TestCase
{
    use AuthenticatesAccounts, DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        app()->instance(StorageCapacity::class, new class extends StorageCapacity
        {
            public function snapshot(): array
            {
                return ['free' => 80 * 1024 ** 3, 'total' => 100 * 1024 ** 3];
            }
        });
    }

    private function draft(): array
    {
        $owner = User::factory()->create();
        $this->signedIn($owner);
        $profile = Profile::query()->where('owner_id', $owner->id)->sole();
        $this->post('/resumes', ['title' => 'Uploaded PDF acceptance', 'locale' => 'en', 'expectedSourceVersion' => $profile->version, 'selectedEntryIds' => []])->assertRedirect();
        $id = (string) Uuid::fromBytes(Resume::query()->where('owner_id', $owner->id)->sole()->id);

        return [$owner, '/resumes/'.$id.'/drafts/en'];
    }

    private function upload(?string $locale = 'en', ?string $body = null, int $status = 201): string
    {
        $body ??= PdfFixture::body();
        $ticket = $this->postJson('/account/storage-reservations', ['operationId' => (string) Uuid::uuid7(), 'category' => 'pdf', 'bytes' => strlen($body)])->assertOk()->json('reservation');
        $ticket = $this->call('PUT', '/account/storage-reservations/'.$ticket['id'].'/content', [], [], [], ['CONTENT_TYPE' => 'application/octet-stream', 'HTTP_ACCEPT' => 'application/json', 'CONTENT_LENGTH' => (string) strlen($body)], $body)->assertOk()->json('reservation');
        $this->postJson('/media/pdfs', ['reservationId' => $ticket['id'], 'expectedVersion' => $ticket['version'], 'name' => 'resume.pdf', 'locale' => $locale])->assertStatus($status);

        return (string) Uuid::fromBytes(Artifact::query()->where('reservation_id', Uuid::fromString($ticket['id'])->getBytes())->sole()->id);
    }

    public function test_owner_can_replace_uploaded_pdf_and_old_bytes_remain_protected(): void
    {
        [$owner, $path] = $this->draft();
        $first = $this->upload();
        $this->putJson($path.'/uploaded-pdf', ['expectedVersion' => 1, 'artifactId' => $first])->assertOk();
        $second = $this->upload(body: PdfFixture::body()."\n");
        $this->putJson($path.'/uploaded-pdf', ['expectedVersion' => 2, 'artifactId' => $second])->assertOk();
        $this->get($path)->assertInertia(fn (Assert $p) => $p->where('draft.version', 3)->where('uploadedPdf.current.artifactId', $second)->has('uploadedPdf.history', 2)->etc());
        $this->get('/media/'.$first.'/content')->assertOk()->assertContent(PdfFixture::body());
        DB::table('storage_references')->where('consumer_type', 'rendition')->delete();
        foreach ([$first, $second] as $id) {
            $this->postJson('/media/'.$id.'/retirement', ['expectedVersion' => 2])->assertConflict();
        }
        $this->assertDatabaseCount('uploaded_draft_pdfs', 2);
        $this->assertDatabaseHas('storage_accounts', ['scope' => 'global', 'used_bytes' => strlen(PdfFixture::body()) * 2 + 1, 'reserved_bytes' => 0]);
    }

    public function test_wrong_language_neutral_failed_changed_and_stale_replacements_preserve_current(): void
    {
        [$owner, $path] = $this->draft();
        $first = $this->upload();
        $this->putJson($path.'/uploaded-pdf', ['expectedVersion' => 1, 'artifactId' => $first])->assertOk();
        foreach ([$this->upload('de'), $this->upload(null), $this->upload(body: PdfFixture::body('/OpenAction 6 0 R', ['<< /S /Launch /F (fixture.exe) >>']), status: 422)] as $id) {
            $this->putJson($path.'/uploaded-pdf', ['expectedVersion' => 2, 'artifactId' => $id])->assertUnprocessable();
        }
        $valid = $this->upload();
        // Fixture setup shares the existing account command throttle across routes.
        $this->travel(61)->seconds();
        $this->putJson($path.'/uploaded-pdf', ['expectedVersion' => 1, 'artifactId' => $valid])->assertConflict();
        $artifact = Artifact::query()->findOrFail(Uuid::fromString($valid)->getBytes());
        Storage::disk('local')->put($artifact->storage_key, 'changed');
        $this->putJson($path.'/uploaded-pdf', ['expectedVersion' => 2, 'artifactId' => $valid])->assertConflict();
        $this->get($path)->assertInertia(fn (Assert $p) => $p->where('draft.version', 2)->where('uploadedPdf.current.artifactId', $first)->has('uploadedPdf.history', 1)->etc());
        $this->get('/media/'.$first.'/content')->assertContent(PdfFixture::body());
        $this->assertDatabaseCount('uploaded_draft_pdfs', 1);
    }

    public function test_authorization_and_missing_locale_do_not_change_any_selection(): void
    {
        [$owner, $path] = $this->draft();
        $id = $this->upload();
        $payload = ['expectedVersion' => 1, 'artifactId' => $id];
        $this->putJson(substr($path, 0, -2).'de/uploaded-pdf', $payload)->assertNotFound();
        foreach ([User::factory()->create(), User::factory()->administrator()->create()] as $other) {
            $this->signedIn($other, $other->is_admin)->putJson($path.'/uploaded-pdf', $payload)->assertNotFound();
        }
        $this->signedIn($owner);
        $other = User::factory()->create();
        $this->signedIn($other);
        $foreign = $this->upload();
        $this->signedIn($owner)->putJson($path.'/uploaded-pdf', ['expectedVersion' => 1, 'artifactId' => $foreign])->assertNotFound();
        DB::table('users')->where('id', $owner->id)->update(['session_generation' => 2]);
        $this->putJson($path.'/uploaded-pdf', $payload)->assertRedirect('/login');
        $this->assertDatabaseCount('uploaded_draft_pdfs', 0);
    }

    public function test_independent_languages_and_normal_form_navigation_and_same_selection_noop(): void
    {
        [$owner, $path] = $this->draft();
        $en = $this->upload();
        $this->put($path.'/uploaded-pdf', ['expectedVersion' => 1, 'artifactId' => $en])->assertRedirect($path)->assertSessionHas('status');
        $this->putJson($path.'/uploaded-pdf', ['expectedVersion' => 2, 'artifactId' => $en])->assertOk();
        $de = $this->upload('de');
        $this->put($path.'/uploaded-pdf', ['expectedVersion' => 2, 'artifactId' => $de])->assertRedirect($path)->assertSessionHasErrors('uploadedPdf');
        $resume = Resume::query()->where('owner_id', $owner->id)->sole();
        $this->post('/resumes/'.Uuid::fromBytes($resume->id).'/drafts', ['locale' => 'de', 'expectedSourceVersion' => 1, 'selectedEntryIds' => []])->assertRedirect();
        $dePath = substr($path, 0, -2).'de';
        $this->get($dePath)->assertInertia(fn (Assert $p) => $p->where('uploadedPdf.current', null)->has('uploadedPdf.history', 0)->etc());
        $this->putJson($dePath.'/uploaded-pdf', ['expectedVersion' => 1, 'artifactId' => $de])->assertOk();
        $this->get($path)->assertInertia(fn (Assert $p) => $p->where('draft.version', 2)->where('uploadedPdf.current.artifactId', $en)->has('uploadedPdf.history', 1)->etc());
        $this->get($dePath)->assertInertia(fn (Assert $p) => $p->where('uploadedPdf.current.artifactId', $de)->etc());
    }

    public function test_generated_preview_and_non_pdf_cannot_be_uploaded_variants_and_capacity_denial_preserves_previous(): void
    {
        [$owner, $path] = $this->draft();
        $first = $this->upload();
        $this->putJson($path.'/uploaded-pdf', ['expectedVersion' => 1, 'artifactId' => $first])->assertOk();
        $generated = $this->postJson($path.'/pdfs', ['expectedVersion' => 2, 'operationId' => (string) Uuid::uuid7()])->assertCreated()->json('rendition.artifactId');
        $this->putJson($path.'/uploaded-pdf', ['expectedVersion' => 2, 'artifactId' => $generated])->assertUnprocessable();
        $artifact = Artifact::query()->findOrFail(Uuid::fromString($first)->getBytes());
        $artifact->forceFill(['detected_mime' => 'text/plain'])->save();
        $this->putJson($path.'/uploaded-pdf', ['expectedVersion' => 2, 'artifactId' => $first])->assertUnprocessable();
        $artifact->forceFill(['detected_mime' => 'application/pdf'])->save();
        app()->instance(StorageCapacity::class, new class extends StorageCapacity
        {
            public function snapshot(): array
            {
                return ['free' => 1, 'total' => 100 * 1024 ** 3];
            }
        });
        $this->postJson('/account/storage-reservations', ['operationId' => (string) Uuid::uuid7(), 'category' => 'pdf', 'bytes' => 100])->assertConflict();
        $this->postJson('/account/storage-reservations', ['operationId' => (string) Uuid::uuid7(), 'category' => 'pdf', 'bytes' => 15728641])->assertUnprocessable();
        $this->get($path)->assertInertia(fn (Assert $p) => $p->where('uploadedPdf.current.artifactId', $first)->has('uploadedPdf.history', 1)->etc());
        $this->get('/media/'.$first.'/content')->assertContent(PdfFixture::body());
    }

    public function test_reselecting_a_retained_file_has_one_current_history_entry_and_keeps_supporting_selection(): void
    {
        [$owner, $path] = $this->draft();
        $first = $this->upload();
        $second = $this->upload();
        $this->patch($path, ['expectedVersion' => 1, 'entries' => [], 'selectedArtifactIds' => [$first]])->assertRedirect();
        foreach ([$first, $second, $first] as $index => $id) {
            $this->putJson($path.'/uploaded-pdf', ['expectedVersion' => 2 + $index, 'artifactId' => $id])->assertOk();
        }
        $this->get($path)->assertInertia(fn (Assert $p) => $p->where('draft.version', 5)->where('draft.selectedArtifactIds', [$first])
            ->where('uploadedPdf.current.artifactId', $first)->has('uploadedPdf.history', 3)->where('uploadedPdf.history.0.current', true)
            ->where('uploadedPdf.history.1.current', false)->where('uploadedPdf.history.2.current', false)->etc());
        $this->get($path.'/media/'.$first.'/content')->assertOk()->assertContent(PdfFixture::body());
        $this->assertDatabaseCount('storage_reservations', 2);
        $this->assertDatabaseCount('artifacts', 2);
    }
}
