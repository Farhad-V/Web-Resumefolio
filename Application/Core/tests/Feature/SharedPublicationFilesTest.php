<?php

namespace Tests\Feature;

use App\Models\Artifact;
use App\Models\ResumeDraft;
use App\Services\ArtifactContent;
use App\Services\StorageCapacity;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Ramsey\Uuid\Uuid;
use Tests\Concerns\AuthenticatesAccounts;
use Tests\Concerns\CreatesRecoveryPublication;
use Tests\Support\AvFixture;
use Tests\Support\PdfFixture;
use Tests\TestCase;

class SharedPublicationFilesTest extends TestCase
{
    use AuthenticatesAccounts, CreatesRecoveryPublication, DatabaseTransactions;

    public function test_explicit_section_pdf_and_template_are_retained_and_require_current_password_scope(): void
    {
        $f = $this->fixture('neither');
        $draft = ResumeDraft::query()->where('resume_id', Uuid::fromString($f['resume'])->getBytes())->sole();
        $entries = $draft->content_json['entries'];
        $entries[] = ['id' => (string) Uuid::uuid7(), 'text' => 'The same evidence also supports this skill.'];
        $presentation = ['template' => 'portfolio', 'sections' => [['entryId' => $entries[0]['id'], 'heading' => 'Project evidence', 'kind' => 'projects', 'artifactIds' => [$f['pdf']], 'youtubeIds' => []]]];
        $presentation['sections'][] = ['entryId' => $entries[1]['id'], 'heading' => 'Skill evidence', 'kind' => 'skills', 'artifactIds' => [$f['pdf']], 'youtubeIds' => []];
        $draftPath = '/resumes/'.$f['resume'].'/drafts/en';
        $this->patchJson($draftPath, ['expectedVersion' => (int) $draft->version, 'entries' => $entries, 'selectedArtifactIds' => [$f['pdf']], 'presentation' => $presentation])->assertRedirect();
        $review = $this->getJson($draftPath.'/publication')->assertOk()->json('candidate');
        $this->assertEquals($presentation, $review['snapshot']['presentation']);
        $publication = $this->postJson($draftPath.'/publications', ['operationId' => (string) Uuid::uuid7(), 'reviewToken' => $review['reviewToken'], 'confirmed' => true,
            'displayName' => 'Section PDF person', 'contactMethod' => 'sample@fixture.invalid'])->assertCreated()->json('publication.id');
        $path = '/resumes/'.$f['resume'].'/publications/'.$publication;
        $command = ['operationId' => (string) Uuid::uuid7(), 'password' => 'Synthetic file sharing phrase!', 'password_confirmation' => 'Synthetic file sharing phrase!', 'includeFiles' => true];
        $share = $this->postJson($path.'/shares', $command)->assertCreated()->json('share');
        $this->patchJson($draftPath, ['expectedVersion' => (int) $draft->version + 1, 'entries' => $entries, 'presentation' => ['template' => 'formal', 'sections' => []]])->assertRedirect();
        $this->get('/shared/files/'.$f['pdf'])->assertForbidden();
        $this->viewer([...$f, 'share' => $share]);
        $this->getJson('/shared/view')->assertOk()->assertJsonPath('content.presentation.template', 'portfolio')->assertJsonPath('content.presentation.sections.0.fileIndexes', [0])
            ->assertJsonPath('content.presentation.sections.1.fileIndexes', [0])
            ->assertJsonMissingPath('content.presentation.sections.0.entryId')->assertJsonPath('content.downloads.uploaded.state', 'disabled');
        $this->get('/shared/files/'.$f['pdf'])->assertOk()->assertStreamedContent(PdfFixture::body());
        $proof = session('viewer');
        $this->signedIn($f['owner'])->patchJson($path.'/shares/'.$share['id'], ['action' => 'disable', 'expectedGeneration' => $share['generation']])->assertOk();
        $this->withSession(['viewer' => $proof])->get('/shared/files/'.$f['pdf'])->assertForbidden();
    }

    private function fixture(string $mode = 'uploaded', bool $include = true): array
    {
        $this->withoutMiddleware(ThrottleRequests::class);
        $f = $this->recoveryPublication();
        $body = PdfFixture::body();
        $ticket = $this->postJson('/account/storage-reservations', ['operationId' => (string) Uuid::uuid7(), 'category' => 'pdf', 'bytes' => strlen($body)])->assertOk()->json('reservation');
        $ticket = $this->call('PUT', '/account/storage-reservations/'.$ticket['id'].'/content', [], [], [], ['CONTENT_TYPE' => 'application/octet-stream', 'HTTP_ACCEPT' => 'application/json', 'CONTENT_LENGTH' => (string) strlen($body)], $body)->assertOk()->json('reservation');
        $pdf = $this->postJson('/media/pdfs', ['reservationId' => $ticket['id'], 'expectedVersion' => $ticket['version'], 'name' => 'selected.pdf', 'locale' => 'en'])->assertCreated()->json('artifact.id');
        $draft = '/resumes/'.$f['resume'].'/drafts/en';
        $this->putJson($draft.'/uploaded-pdf', ['expectedVersion' => 2, 'artifactId' => $pdf])->assertOk();
        $this->putJson($draft.'/pdf-downloads', ['expectedVersion' => 2, 'expectedDraftVersion' => 3, 'mode' => $mode])->assertOk();
        $review = $this->getJson($draft.'/publication')->assertOk()->json('candidate.reviewToken');
        $publication = $this->postJson($draft.'/publications', ['operationId' => (string) Uuid::uuid7(), 'reviewToken' => $review, 'confirmed' => true, 'displayName' => 'Selected viewer person', 'contactMethod' => 'viewer@fixture.invalid'])->assertCreated()->json('publication.id');
        $path = '/resumes/'.$f['resume'].'/publications/'.$publication;
        $share = $this->postJson($path.'/shares', ['operationId' => (string) Uuid::uuid7(), 'password' => 'Synthetic file sharing phrase!', 'password_confirmation' => 'Synthetic file sharing phrase!', 'includeFiles' => $include])->assertCreated()->json('share');

        return [...$f, 'path' => $path, 'publication' => $publication, 'pdf' => $pdf, 'share' => $share];
    }

    private function viewer(array $f): void
    {
        Auth::forgetGuards();
        $this->flushSession();
        $this->postJson('/shared/access', ['shareToken' => parse_url($f['share']['url'], PHP_URL_FRAGMENT), 'password' => 'Synthetic file sharing phrase!'])->assertOk();
    }

    public function test_explicit_file_share_delivers_only_exact_enabled_uploaded_pdf(): void
    {
        $f = $this->fixture();
        $url = '/shared/pdfs/uploaded/'.$f['pdf'];
        $this->viewer($f);
        $this->getJson('/shared/view')->assertOk()->assertJsonPath('content.downloads.uploaded.state', 'available')->assertJsonMissingPath('content.ownerId');
        $this->get($url)->assertOk()->assertStreamedContent(PdfFixture::body())->assertHeader('Cache-Control', 'no-store, private');
        $this->head($url)->assertOk()->assertContent('');
        $this->get($url, ['Range' => 'bytes=0-4'])->assertStatus(206)->assertStreamedContent('%PDF-');
        $this->get('/shared/pdfs/generated/'.$f['pdf'])->assertNotFound();
        $this->get('/shared/files/'.$f['pdf'])->assertNotFound();
        $this->get('/shared/pdfs/uploaded/'.Uuid::uuid7())->assertNotFound();
        $this->assertGuest();
    }

    public function test_all_four_publication_modes_keep_exact_generated_and_uploaded_choices(): void
    {
        foreach (['neither', 'generated', 'uploaded', 'both'] as $mode) {
            $f = $this->fixture($mode);
            $generated = null;
            if (in_array($mode, ['generated', 'both'], true)) {
                $generated = $this->postJson($f['path'].'/pdfs', ['operationId' => (string) Uuid::uuid7()])->assertCreated()->json('rendition.artifactId');
            }
            $this->viewer($f);
            $view = $this->getJson('/shared/view')->assertOk();
            foreach (['generated', 'uploaded'] as $variant) {
                $enabled = $mode === $variant || $mode === 'both';
                $view->assertJsonPath('content.downloads.'.$variant.'.state', $enabled ? 'available' : 'disabled');
                $id = $variant === 'uploaded' ? $f['pdf'] : ($generated ?? $f['pdf']);
                $response = $this->get('/shared/pdfs/'.$variant.'/'.$id);
                $enabled ? $response->assertOk()->assertHeader('Content-Type', 'application/pdf') : $response->assertNotFound();
            }
            $this->get('/shared/files/'.$f['pdf'])->assertNotFound();
        }
    }

    public function test_text_only_links_never_gain_file_scope_and_changed_operation_conflicts(): void
    {
        $f = $this->fixture(include: false);
        $row = DB::table('publication_shares')->where('owner_id', $f['owner']->id)->sole();
        $this->postJson($f['path'].'/shares', ['operationId' => (string) Uuid::fromBytes($row->operation_id), 'password' => 'Synthetic file sharing phrase!', 'password_confirmation' => 'Synthetic file sharing phrase!', 'includeFiles' => true])->assertConflict();
        $this->viewer($f);
        $this->getJson('/shared/view')->assertOk()->assertJsonMissingPath('content.files')->assertJsonMissingPath('content.downloads');
        $this->get('/shared/pdfs/uploaded/'.$f['pdf'])->assertNotFound();
    }

    public function test_no_proof_wrong_link_and_private_owner_login_do_not_authorize_delivery(): void
    {
        $f = $this->fixture();
        $url = '/shared/pdfs/uploaded/'.$f['pdf'];
        $this->get($url)->assertForbidden()->assertHeader('Cache-Control', 'no-store, private');
        $this->viewer($f);
        $proof = session('viewer');
        $other = $this->fixture();
        $this->viewer($other);
        $this->get($url)->assertNotFound();
        $this->withSession(['viewer' => $proof])->get('/shared/pdfs/uploaded/'.$other['pdf'])->assertNotFound();
        $this->get('/shared/pdfs/uploaded/not-a-uuid')->assertNotFound();
    }

    public function test_revoked_share_denies_head_range_conditional_and_download_without_metadata_leak(): void
    {
        foreach (['password', 'disable'] as $action) {
            $f = $this->fixture();
            $this->viewer($f);
            $proof = session('viewer');
            $command = ['action' => $action, 'expectedGeneration' => 1];
            if ($action === 'password') {
                $command += ['password' => 'Changed file sharing phrase!', 'password_confirmation' => 'Changed file sharing phrase!'];
            }
            $this->signedIn($f['owner'])->patchJson($f['path'].'/shares/'.$f['share']['id'], $command)->assertOk();
            Auth::forgetGuards();
            $this->flushSession();
            $url = '/shared/pdfs/uploaded/'.$f['pdf'];
            foreach ([['GET', $url, []], ['HEAD', $url, []], ['GET', $url.'?download=1', ['Range' => 'bytes=0-4']], ['GET', $url, ['If-None-Match' => '"'.hash('sha256', PdfFixture::body()).'"', 'If-Range' => '"'.hash('sha256', PdfFixture::body()).'"']]] as [$method, $path, $headers]) {
                $this->withSession(['viewer' => $proof])->call($method, $path, [], [], [], $this->transformHeadersToServerVars($headers))->assertForbidden()->assertHeaderMissing('ETag')->assertHeader('Cache-Control', 'no-store, private');
            }
        }
    }

    public function test_revocation_during_actual_byte_verification_rejects_before_stream_emission(): void
    {
        $f = $this->fixture();
        $this->viewer($f);
        $shareId = Uuid::fromString($f['share']['id'])->getBytes();
        app()->instance(ArtifactContent::class, new class(app(StorageCapacity::class), $shareId) extends ArtifactContent
        {
            public function __construct(StorageCapacity $capacity, private string $shareId)
            {
                parent::__construct($capacity);
            }

            public function verified(Artifact $artifact)
            {
                $file = parent::verified($artifact);
                DB::table('publication_shares')->where('id', $this->shareId)->increment('generation');

                return $file;
            }
        });
        $this->get('/shared/pdfs/uploaded/'.$f['pdf'])->assertForbidden()->assertHeaderMissing('ETag')->assertDontSee('%PDF-');
    }

    public function test_missing_generated_output_is_explicit_and_never_falls_back_to_uploaded(): void
    {
        $f = $this->fixture('generated');
        $this->viewer($f);
        $this->getJson('/shared/view')->assertOk()->assertJsonPath('content.downloads.generated.state', 'missing')->assertJsonPath('content.downloads.generated.url', null)->assertJsonPath('content.downloads.uploaded.state', 'disabled');
        $this->get('/shared/pdfs/generated/'.$f['pdf'])->assertNotFound();
        $this->get('/shared/pdfs/uploaded/'.$f['pdf'])->assertNotFound();
    }

    public function test_withdrawal_archival_suspension_and_expiry_deny_existing_file_proof(): void
    {
        $f = $this->fixture();
        $this->viewer($f);
        $proof = session('viewer');
        $url = '/shared/pdfs/uploaded/'.$f['pdf'];
        DB::table('users')->where('id', $f['owner']->id)->update(['state' => 'suspended']);
        $this->withSession(['viewer' => $proof])->get($url)->assertForbidden();
        DB::table('users')->where('id', $f['owner']->id)->update(['state' => 'active']);
        DB::table('resumes')->where('owner_id', $f['owner']->id)->update(['archived_at' => now()]);
        $this->withSession(['viewer' => $proof])->head($url)->assertForbidden();
        DB::table('resumes')->where('owner_id', $f['owner']->id)->update(['archived_at' => null]);
        foreach (['lastSeenAt' => 1800, 'startedAt' => 28800] as $field => $seconds) {
            $expired = [...$proof, $field => now()->timestamp - $seconds];
            $this->withSession(['viewer' => $expired])->get($url, ['Range' => 'bytes=0-4'])->assertForbidden();
        }
        $this->signedIn($f['owner'])->postJson($f['path'].'/withdrawal', ['operationId' => (string) Uuid::uuid7(), 'expectedLiveVersion' => 2, 'confirmed' => true])->assertOk();
        $this->withSession(['viewer' => $proof])->get($url)->assertForbidden();
    }

    private function textFile(string $body): string
    {
        $ticket = $this->postJson('/account/storage-reservations', ['operationId' => (string) Uuid::uuid7(), 'category' => 'text', 'bytes' => strlen($body)])->assertOk()->json('reservation');
        $ticket = $this->call('PUT', '/account/storage-reservations/'.$ticket['id'].'/content', [], [], [], ['CONTENT_TYPE' => 'application/octet-stream', 'HTTP_ACCEPT' => 'application/json', 'CONTENT_LENGTH' => (string) strlen($body)], $body)->assertOk()->json('reservation');

        return $this->postJson('/media/text', ['reservationId' => $ticket['id'], 'expectedVersion' => $ticket['version'], 'name' => 'selected-evidence.txt', 'locale' => 'en'])->assertCreated()->json('artifact.id');
    }

    public function test_selected_media_is_exact_retained_and_unselected_evidence_and_pdf_bypass_are_denied(): void
    {
        $f = $this->fixture('neither');
        $body = "Exact selected evidence.\nSecond line in the admitted plain-text format.";
        $selected = $this->textFile($body);
        $unselected = $this->textFile('Private unselected evidence');
        $draft = '/resumes/'.$f['resume'].'/drafts/en';
        $this->patch($draft, ['expectedVersion' => 3, 'entries' => [['id' => (string) Uuid::uuid7(), 'text' => 'Selected public text']], 'selectedArtifactIds' => [$selected, $f['pdf']], 'selectedYoutubeIds' => []])->assertRedirect();
        $review = $this->getJson($draft.'/publication')->assertOk()->json('candidate.reviewToken');
        $pub = $this->postJson($draft.'/publications', ['operationId' => (string) Uuid::uuid7(), 'reviewToken' => $review, 'confirmed' => true, 'displayName' => 'Media viewer person', 'contactMethod' => 'media@fixture.invalid'])->assertCreated()->json('publication.id');
        $f['share'] = $this->postJson('/resumes/'.$f['resume'].'/publications/'.$pub.'/shares', ['operationId' => (string) Uuid::uuid7(), 'password' => 'Synthetic file sharing phrase!', 'password_confirmation' => 'Synthetic file sharing phrase!', 'includeFiles' => true])->assertCreated()->json('share');
        $this->patch($draft, ['expectedVersion' => 4, 'entries' => [['id' => (string) Uuid::uuid7(), 'text' => 'Later private draft']], 'selectedArtifactIds' => [], 'selectedYoutubeIds' => []])->assertRedirect();
        $this->viewer($f);
        $this->getJson('/shared/view')->assertOk()->assertJsonCount(1, 'content.files')->assertJsonPath('content.files.0.url', '/shared/files/'.$selected)->assertDontSee($unselected);
        $this->get('/shared/files/'.$selected)->assertOk()->assertStreamedContent($body)->assertHeader('Content-Type', 'text/plain; charset=UTF-8')->assertHeader('X-Content-Type-Options', 'nosniff');
        $this->get('/shared/files/'.$unselected)->assertNotFound();
        $this->get('/shared/files/'.$f['pdf'])->assertNotFound();
        $this->get('/shared/pdfs/uploaded/'.$f['pdf'])->assertNotFound();
    }

    public function test_normalized_image_and_real_audio_video_streams_keep_exact_selected_bytes_and_ranges(): void
    {
        $f = $this->fixture('neither');
        $image = imagecreatetruecolor(8, 5);
        ob_start();
        imagepng($image);
        $png = ob_get_clean();
        imagedestroy($image);
        $selected = [];
        $outputs = [];
        foreach ([['image', 'images', 'image.png', $png, 'image/png'], ['audio', 'av', 'audio.mp3', AvFixture::mp3(), 'audio/mpeg'], ['video', 'av', 'video.mp4', AvFixture::encode('mp4'), 'video/mp4'], ['video', 'av', 'video.webm', AvFixture::encode('webm'), 'video/webm']] as [$category, $endpoint, $name, $body, $mime]) {
            $ticket = $this->postJson('/account/storage-reservations', ['operationId' => (string) Uuid::uuid7(), 'category' => $category, 'bytes' => strlen($body)])->assertOk()->json('reservation');
            $ticket = $this->call('PUT', '/account/storage-reservations/'.$ticket['id'].'/content', [], [], [], ['CONTENT_TYPE' => 'application/octet-stream', 'HTTP_ACCEPT' => 'application/json', 'CONTENT_LENGTH' => (string) strlen($body)], $body)->assertOk()->json('reservation');
            $id = $this->postJson('/media/'.$endpoint, ['reservationId' => $ticket['id'], 'expectedVersion' => $ticket['version'], 'name' => $name, 'locale' => 'en'])->assertCreated()->json('artifact.id');
            $artifact = Artifact::query()->findOrFail(Uuid::fromString($id)->getBytes());
            $selected[] = $id;
            $outputs[$id] = [Storage::disk('local')->get($artifact->storage_key), $mime];
        }
        $draft = '/resumes/'.$f['resume'].'/drafts/en';
        $this->patch($draft, ['expectedVersion' => 3, 'entries' => [['id' => (string) Uuid::uuid7(), 'text' => 'Real selected media']], 'selectedArtifactIds' => $selected, 'selectedYoutubeIds' => []])->assertRedirect();
        $review = $this->getJson($draft.'/publication')->assertOk()->json('candidate.reviewToken');
        $pub = $this->postJson($draft.'/publications', ['operationId' => (string) Uuid::uuid7(), 'reviewToken' => $review, 'confirmed' => true, 'displayName' => 'Media samples', 'contactMethod' => 'samples@fixture.invalid'])->assertCreated()->json('publication.id');
        $f['share'] = $this->postJson('/resumes/'.$f['resume'].'/publications/'.$pub.'/shares', ['operationId' => (string) Uuid::uuid7(), 'password' => 'Synthetic file sharing phrase!', 'password_confirmation' => 'Synthetic file sharing phrase!', 'includeFiles' => true])->assertCreated()->json('share');
        $this->viewer($f);
        $this->getJson('/shared/view')->assertOk()->assertJsonCount(4, 'content.files');
        foreach ($outputs as $id => [$body, $mime]) {
            $url = '/shared/files/'.$id;
            $this->get($url)->assertOk()->assertStreamedContent($body)->assertHeader('Content-Type', $mime)->assertHeader('Cache-Control', 'no-store, private');
            $this->get($url, ['Range' => 'bytes=0-7'])->assertStatus(206)->assertStreamedContent(substr($body, 0, 8));
            $this->head($url)->assertOk()->assertContent('')->assertHeader('Content-Length', (string) strlen($body));
        }
    }

    public function test_corrupt_bytes_or_wrong_language_never_serve_a_conditional_or_fallback_pdf(): void
    {
        $f = $this->fixture();
        $artifact = Artifact::query()->findOrFail(Uuid::fromString($f['pdf'])->getBytes());
        Storage::disk('local')->put($artifact->storage_key, 'Changed synthetic bytes');
        $this->viewer($f);
        $url = '/shared/pdfs/uploaded/'.$f['pdf'];
        $this->get($url, ['If-None-Match' => '"'.bin2hex($artifact->sha256).'"'])->assertConflict()->assertHeaderMissing('ETag')->assertDontSee('reservations/')->assertDontSee('Changed synthetic bytes');
        $artifact->forceFill(['locale' => 'de'])->save();
        $this->getJson('/shared/view')->assertOk()->assertJsonPath('content.downloads.uploaded.state', 'unavailable')->assertJsonPath('content.downloads.uploaded.url', null);
        $this->get($url)->assertNotFound();
    }
}
