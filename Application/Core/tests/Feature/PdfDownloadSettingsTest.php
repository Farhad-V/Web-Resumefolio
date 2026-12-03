<?php

namespace Tests\Feature;

use App\Models\Profile;
use App\Models\Resume;
use App\Models\ResumeDraft;
use App\Models\User;
use App\Services\DraftPdfRenderer;
use App\Services\PdfDownloadSettings;
use App\Services\StorageCapacity;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;
use Ramsey\Uuid\Uuid;
use Tests\Concerns\AuthenticatesAccounts;
use Tests\Support\PdfFixture;
use Tests\TestCase;

class PdfDownloadSettingsTest extends TestCase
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
        $this->post('/resumes', ['title' => 'PDF download choices', 'locale' => 'en', 'expectedSourceVersion' => $profile->version, 'selectedEntryIds' => []])->assertRedirect();
        $id = (string) Uuid::fromBytes(Resume::query()->where('owner_id', $owner->id)->sole()->id);

        return [$owner, '/resumes/'.$id.'/drafts/en'];
    }

    public function test_default_neither_and_all_four_modes_are_saved_independently_of_content(): void
    {
        [$owner, $path] = $this->draft();
        $this->get($path)->assertInertia(fn (Assert $p) => $p->where('pdfDownloads.mode', 'neither')->where('pdfDownloads.version', 1)->etc());
        foreach (['generated', 'uploaded', 'both', 'neither'] as $index => $mode) {
            $this->putJson($path.'/pdf-downloads', ['expectedVersion' => $index + 1, 'expectedDraftVersion' => 1, 'mode' => $mode])->assertOk();
            $this->get($path)->assertInertia(fn (Assert $p) => $p->where('pdfDownloads.mode', $mode)->where('pdfDownloads.version', $index + 2)->where('draft.version', 1)->etc());
        }
    }

    private function upload(): string
    {
        $body = PdfFixture::body();
        $ticket = $this->postJson('/account/storage-reservations', ['operationId' => (string) Uuid::uuid7(), 'category' => 'pdf', 'bytes' => strlen($body)])->assertOk()->json('reservation');
        $ticket = $this->call('PUT', '/account/storage-reservations/'.$ticket['id'].'/content', [], [], [], ['CONTENT_TYPE' => 'application/octet-stream', 'HTTP_ACCEPT' => 'application/json', 'CONTENT_LENGTH' => (string) strlen($body)], $body)->assertOk()->json('reservation');

        return $this->postJson('/media/pdfs', ['reservationId' => $ticket['id'], 'expectedVersion' => $ticket['version'], 'name' => 'choices.pdf', 'locale' => 'en'])->assertCreated()->json('artifact.id');
    }

    private function generated(string $path, int $version = 1): string
    {
        return $this->postJson($path.'/pdfs', ['expectedVersion' => $version, 'operationId' => (string) Uuid::uuid7()])->assertCreated()->json('rendition.artifactId');
    }

    public function test_four_modes_enforce_actual_downloads_including_head_ranges_and_owner_library_independence(): void
    {
        [$owner, $path] = $this->draft();
        $uploaded = $this->upload();
        $this->putJson($path.'/uploaded-pdf', ['expectedVersion' => 1, 'artifactId' => $uploaded])->assertOk();
        $generated = $this->generated($path, 2);
        foreach (['generated', 'uploaded', 'both', 'neither'] as $index => $mode) {
            $this->putJson($path.'/pdf-downloads', ['expectedVersion' => $index + 1, 'expectedDraftVersion' => 2, 'mode' => $mode])->assertOk();
            foreach (['generated' => $generated, 'uploaded' => $uploaded] as $variant => $id) {
                $allowed = $mode === $variant || $mode === 'both';
                $url = $path.'/pdf-downloads/'.$variant.'/'.$id;
                if ($allowed) {
                    $body = $this->get($url)->assertOk()->assertHeader('Cache-Control', 'no-store, private')->assertHeader('X-Content-Type-Options', 'nosniff')->getContent();
                    $this->head($url)->assertOk()->assertContent('');
                    $this->get($url, ['Range' => 'bytes=0-4'])->assertStatus(206)->assertContent('%PDF-');
                    $this->get($url, ['If-None-Match' => '"'.hash('sha256', $body).'"'])->assertOk();
                } else {
                    $this->get($url)->assertNotFound();
                    $this->head($url)->assertNotFound();
                    $this->get($url, ['Range' => 'bytes=0-4', 'If-Range' => 'old-etag'])->assertNotFound();
                }
            }
        }
        $this->get('/media/'.$uploaded.'/content')->assertOk()->assertContent(PdfFixture::body());
        $this->assertDatabaseCount('storage_reservations', 2);
    }

    public function test_missing_failed_processing_and_stale_generated_outputs_never_fall_back(): void
    {
        [$owner, $path] = $this->draft();
        $this->putJson($path.'/pdf-downloads', ['expectedVersion' => 1, 'expectedDraftVersion' => 1, 'mode' => 'both'])->assertOk();
        $this->get($path)->assertInertia(fn (Assert $p) => $p->where('pdfDownloads.generated.state', 'missing')->where('pdfDownloads.uploaded.state', 'missing')->etc());
        app()->instance(DraftPdfRenderer::class, new class extends DraftPdfRenderer
        {
            public function render(array $inputs): string
            {
                $state = app(PdfDownloadSettings::class)->summary(ResumeDraft::query()->sole());
                if ($state['generated']['state'] !== 'processing') {
                    throw new \RuntimeException('Expected an explicitly unconfirmed attempt.');
                }
                abort(503, 'Synthetic renderer failure.');
            }
        });
        $this->postJson($path.'/pdfs', ['expectedVersion' => 1, 'operationId' => (string) Uuid::uuid7()])->assertStatus(503);
        $this->get($path)->assertInertia(fn (Assert $p) => $p->where('pdfDownloads.generated.state', 'failed')->where('pdfDownloads.generated.artifactId', null)->etc());
        app()->forgetInstance(DraftPdfRenderer::class);
        $old = $this->generated($path);
        $url = $path.'/pdf-downloads/generated/'.$old;
        $this->get($url)->assertOk();
        $this->patch($path, ['expectedVersion' => 1, 'entries' => [['id' => (string) Uuid::uuid7(), 'text' => 'New saved version.']]])->assertRedirect();
        $this->get($path)->assertInertia(fn (Assert $p) => $p->where('pdfDownloads.generated.state', 'stale')->where('pdfDownloads.generated.artifactId', null)->etc());
        $this->get($url)->assertNotFound();
        $this->head($url)->assertNotFound();
        $this->get('/media/'.$old.'/content')->assertOk();
    }

    public function test_settings_conflicts_noops_validation_and_normal_form_redirects_preserve_content(): void
    {
        [$owner, $path] = $this->draft();
        $payload = ['expectedVersion' => 1, 'expectedDraftVersion' => 1, 'mode' => 'both'];
        $this->put($path.'/pdf-downloads', $payload)->assertRedirect($path)->assertSessionHas('status');
        $this->putJson($path.'/pdf-downloads', [...$payload, 'mode' => 'uploaded'])->assertConflict();
        $this->put($path.'/pdf-downloads', $payload)->assertRedirect($path)->assertSessionHasErrors('pdfDownloads');
        $this->putJson($path.'/pdf-downloads', [...$payload, 'expectedVersion' => 2])->assertOk();
        $this->putJson($path.'/pdf-downloads', [...$payload, 'expectedVersion' => 2, 'mode' => 'invalid'])->assertUnprocessable();
        $this->putJson($path.'/pdf-downloads', [...$payload, 'expectedVersion' => 2, 'extra' => true])->assertUnprocessable();
        $this->patch($path, ['expectedVersion' => 1, 'entries' => []])->assertRedirect();
        $this->putJson($path.'/pdf-downloads', [...$payload, 'expectedVersion' => 2, 'mode' => 'neither'])->assertConflict();
        $this->get($path)->assertInertia(fn (Assert $p) => $p->where('draft.version', 2)->where('pdfDownloads.version', 2)->where('pdfDownloads.mode', 'both')->etc());
        $this->assertDatabaseCount('storage_reservations', 0);
    }

    public function test_language_isolation_and_foreign_admin_revoked_access_and_wrong_artifact_denial(): void
    {
        [$owner, $path] = $this->draft();
        $generated = $this->generated($path);
        $payload = ['expectedVersion' => 1, 'expectedDraftVersion' => 1, 'mode' => 'generated'];
        $this->putJson($path.'/pdf-downloads', $payload)->assertOk();
        $url = $path.'/pdf-downloads/generated/'.$generated;
        $this->get($path.'/pdf-downloads/uploaded/'.$generated)->assertNotFound();
        $this->get($path.'/pdf-downloads/generated/'.Uuid::uuid7())->assertNotFound();
        $resume = Resume::query()->where('owner_id', $owner->id)->sole();
        $this->post('/resumes/'.Uuid::fromBytes($resume->id).'/drafts', ['locale' => 'de', 'expectedSourceVersion' => 1, 'selectedEntryIds' => []])->assertRedirect();
        $dePath = substr($path, 0, -2).'de';
        $this->get($dePath)->assertInertia(fn (Assert $p) => $p->where('pdfDownloads.mode', 'neither')->etc());
        $this->putJson($dePath.'/pdf-downloads', $payload)->assertOk();
        $this->get($dePath)->assertInertia(fn (Assert $p) => $p->where('pdfDownloads.generated.state', 'missing')->etc());
        $this->get($dePath.'/pdf-downloads/generated/'.$generated)->assertNotFound();
        foreach ([User::factory()->create(), User::factory()->administrator()->create()] as $other) {
            $this->signedIn($other, $other->is_admin)->putJson($path.'/pdf-downloads', $payload)->assertNotFound();
            $this->get($url)->assertNotFound();
        }
        $this->signedIn($owner);
        DB::table('users')->where('id', $owner->id)->update(['session_generation' => 2]);
        $this->get($url)->assertRedirect('/login');
        $this->putJson($path.'/pdf-downloads', $payload)->assertUnauthorized();
    }
}
