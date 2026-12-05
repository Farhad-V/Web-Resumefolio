<?php

namespace Tests\Feature;

use App\Models\Profile;
use App\Services\PublicationPdfRenderer;
use App\Services\PublicationShares;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Facades\Auth;
use Ramsey\Uuid\Uuid;
use Tests\Concerns\AuthenticatesAccounts;
use Tests\Concerns\CreatesRecoveryPublication;
use Tests\Support\PdfFixture;
use Tests\TestCase;

class ProtectedSharingAcceptanceTest extends TestCase
{
    use AuthenticatesAccounts, CreatesRecoveryPublication, DatabaseTransactions;

    private const PASSWORD = 'Synthetic integrated sharing phrase!';

    private function upload(string $body, string $locale, string $category = 'pdf'): string
    {
        $ticket = $this->postJson('/account/storage-reservations', ['operationId' => (string) Uuid::uuid7(), 'category' => $category, 'bytes' => strlen($body)])->assertOk()->json('reservation');
        $ticket = $this->call('PUT', '/account/storage-reservations/'.$ticket['id'].'/content', [], [], [], ['CONTENT_TYPE' => 'application/octet-stream', 'HTTP_ACCEPT' => 'application/json', 'CONTENT_LENGTH' => (string) strlen($body)], $body)->assertOk()->json('reservation');

        return $this->postJson('/media/'.($category === 'pdf' ? 'pdfs' : 'text'), ['reservationId' => $ticket['id'], 'expectedVersion' => $ticket['version'], 'name' => 'integrated.'.($category === 'text' ? 'txt' : 'pdf'), 'locale' => $locale])->assertCreated()->json('artifact.id');
    }

    private function publish(string $draft, string $name): string
    {
        $review = $this->getJson($draft.'/publication')->assertOk()->json('candidate.reviewToken');
        $id = $this->postJson($draft.'/publications', ['operationId' => (string) Uuid::uuid7(), 'reviewToken' => $review, 'confirmed' => true, 'displayName' => $name, 'contactMethod' => 'integrated@fixture.invalid'])->assertCreated()->json('publication.id');

        return substr($draft, 0, strpos($draft, '/drafts/')).'/publications/'.$id;
    }

    private function share(string $path, bool $youtube = false): array
    {
        return $this->postJson($path.'/shares', ['operationId' => (string) Uuid::uuid7(), 'password' => self::PASSWORD, 'password_confirmation' => self::PASSWORD,
            'includeFiles' => true, 'includeYoutube' => $youtube])->assertCreated()->json('share');
    }

    private function admit(array $share, string $password = self::PASSWORD): array
    {
        Auth::forgetGuards();
        $this->flushSession();
        $this->postJson('/shared/access', ['shareToken' => parse_url($share['url'], PHP_URL_FRAGMENT), 'password' => $password])->assertOk();
        $this->assertGuest();

        return session('viewer');
    }

    private function fixture(): array
    {
        $this->withoutMiddleware(ThrottleRequests::class);
        $f = $this->recoveryPublication();
        $en = '/resumes/'.$f['resume'].'/drafts/en';
        $de = '/resumes/'.$f['resume'].'/drafts/de';
        $enPdf = $this->upload(PdfFixture::body(), 'en');
        $dePdf = $this->upload(PdfFixture::body()."\n", 'de');
        $text = $this->upload('Selected integrated evidence text.', 'en', 'text');
        $youtube = $this->postJson('/media/youtube', ['url' => 'https://youtu.be/M7lc1UVf-VE', 'name' => 'Selected integrated video', 'locale' => 'en'])->assertCreated()->json('link.id');
        $this->putJson($en.'/uploaded-pdf', ['expectedVersion' => 2, 'artifactId' => $enPdf])->assertOk();
        $this->patch($en, ['expectedVersion' => 3, 'entries' => [['id' => (string) Uuid::uuid7(), 'text' => 'Exact reviewed English.']], 'selectedArtifactIds' => [$text], 'selectedYoutubeIds' => [$youtube]])->assertRedirect();
        $this->putJson($en.'/pdf-downloads', ['expectedVersion' => 2, 'expectedDraftVersion' => 4, 'mode' => 'both'])->assertOk();
        $enPath = $this->publish($en, 'Integrated English owner');
        $generated = $this->postJson($enPath.'/pdfs', ['operationId' => (string) Uuid::uuid7()])->assertCreated()->json('rendition.artifactId');
        $generatedBody = $this->get($enPath.'/media/'.$generated)->assertOk()->getContent();
        $this->post('/resumes/'.$f['resume'].'/drafts', ['locale' => 'de', 'expectedSourceVersion' => 1, 'selectedEntryIds' => []])->assertRedirect();
        $this->patch($de, ['expectedVersion' => 1, 'entries' => [['id' => (string) Uuid::uuid7(), 'text' => 'Exakter deutscher Inhalt.']]])->assertRedirect();
        $this->putJson($de.'/uploaded-pdf', ['expectedVersion' => 2, 'artifactId' => $dePdf])->assertOk();
        $this->putJson($de.'/pdf-downloads', ['expectedVersion' => 1, 'expectedDraftVersion' => 3, 'mode' => 'uploaded'])->assertOk();
        $dePath = $this->publish($de, 'Integrated German owner');

        return [...$f, 'en' => $en, 'de' => $de, 'enPath' => $enPath, 'dePath' => $dePath, 'enPdf' => $enPdf, 'dePdf' => $dePdf,
            'text' => $text, 'youtube' => $youtube, 'generated' => $generated, 'generatedBody' => $generatedBody, 'enShare' => $this->share($enPath, true), 'deShare' => $this->share($dePath)];
    }

    public function test_fresh_password_rotation_and_disable_cover_combined_exact_language_delivery(): void
    {
        $f = $this->fixture();
        $old = $this->admit($f['enShare']);
        $view = $this->getJson('/shared/view')->assertOk()->assertJsonPath('content.locale', 'en')->assertJsonPath('content.entries.0.text', 'Exact reviewed English.')->assertJsonMissingPath('content.ownerId');
        $oldKey = $view->json('content.youtube.0.key');
        $this->get('/shared/pdfs/generated/'.$f['generated'])->assertOk()->assertStreamedContent($f['generatedBody']);
        $this->get('/shared/pdfs/uploaded/'.$f['enPdf'])->assertOk()->assertStreamedContent(PdfFixture::body());
        $this->get('/shared/pdfs/uploaded/'.$f['dePdf'])->assertNotFound();
        foreach (['/workspace', '/workspace/media', $f['enPath'], '/media/'.$f['enPdf'].'/content'] as $private) {
            $this->getJson($private)->assertUnauthorized();
        }
        $password = 'Changed integrated sharing phrase!';
        $this->signedIn($f['owner'])->patchJson($f['enPath'].'/shares/'.$f['enShare']['id'], ['action' => 'password', 'expectedGeneration' => 1, 'password' => $password, 'password_confirmation' => $password])->assertOk();
        Auth::forgetGuards();
        $this->flushSession();
        $this->postJson('/shared/access', ['shareToken' => parse_url($f['enShare']['url'], PHP_URL_FRAGMENT), 'password' => self::PASSWORD])->assertUnprocessable();
        $this->withSession(['viewer' => $old])->getJson('/shared/view')->assertForbidden();
        $new = $this->admit($f['enShare'], $password);
        $key = $this->getJson('/shared/view')->assertOk()->json('content.youtube.0.key');
        $this->assertNotSame($oldKey, $key);
        $this->get('/shared/pdfs/generated/'.$f['generated'], ['Range' => 'bytes=0-8'])->assertStatus(206)->assertStreamedContent(substr($f['generatedBody'], 0, 9));
        $this->get('/shared/files/'.$f['text'])->assertOk()->assertStreamedContent('Selected integrated evidence text.');
        $this->get('/shared/youtube/'.$f['youtube'].'/watch')->assertRedirect('https://www.youtube.com/watch?v=M7lc1UVf-VE');
        $this->admit($f['deShare']);
        $this->getJson('/shared/view')->assertOk()->assertJsonPath('content.locale', 'de')->assertJsonPath('content.downloads.generated.state', 'disabled')->assertJsonMissingPath('content.youtube');
        $this->get('/shared/pdfs/uploaded/'.$f['dePdf'])->assertOk()->assertStreamedContent(PdfFixture::body()."\n");
        $this->get('/shared/pdfs/uploaded/'.$f['enPdf'])->assertNotFound();
        $this->get('/shared/pdfs/generated/'.$f['generated'])->assertNotFound();
        $this->signedIn($f['owner'])->patchJson($f['enPath'].'/shares/'.$f['enShare']['id'], ['action' => 'disable', 'expectedGeneration' => 2])->assertOk();
        Auth::forgetGuards();
        $this->flushSession();
        foreach (['/shared/view', '/shared/pdfs/generated/'.$f['generated'], '/shared/pdfs/uploaded/'.$f['enPdf'], '/shared/files/'.$f['text'], '/shared/youtube/'.$f['youtube'].'/player', '/shared/youtube/'.$f['youtube'].'/watch'] as $path) {
            $this->withSession(['viewer' => $new])->get($path, ['Accept' => 'application/json', 'Range' => 'bytes=0-4', 'If-None-Match' => '*'])->assertForbidden()->assertHeaderMissing('Location')->assertHeaderMissing('ETag');
            $this->withSession(['viewer' => $new])->head($path, ['Accept' => 'application/json'])->assertForbidden();
        }
        $this->withSession(['viewer' => $new])->get('/shared/view')->assertRedirect('/shared');
        $this->postJson('/shared/access', ['shareToken' => parse_url($f['enShare']['url'], PHP_URL_FRAGMENT), 'password' => $password])->assertUnprocessable();
        $this->admit($f['deShare']);
        $this->get('/shared/pdfs/uploaded/'.$f['dePdf'])->assertOk()->assertStreamedContent(PdfFixture::body()."\n");
    }

    public function test_profile_variant_and_new_publication_changes_preserve_old_share_and_actual_set(): void
    {
        $f = $this->fixture();
        $app = $this->postJson('/resumes/'.$f['resume'].'/submission-contexts', ['operationId' => (string) Uuid::uuid7(), 'company' => 'Synthetic integrated company', 'opportunityTitle' => 'Synthetic role'])->assertCreated()->json('application.id');
        $context = '/resumes/'.$f['resume'].'/submission-contexts/'.$app;
        $review = $this->postJson($context.'/review', ['expectedVersion' => 1, 'locale' => 'en', 'resumeMode' => 'uploaded', 'resumeArtifactId' => $f['enPdf'], 'coverLetterKind' => 'text', 'actualCoverLetter' => " Exact historical letter.\n ", 'supportingArtifactIds' => [$f['text']], 'submittedAt' => '2026-12-05T12:00:00Z', 'submittedTimezone' => 'Europe/Berlin', 'channel' => 'manual'])->assertOk()->json('review.captureReview');
        $event = $this->postJson($context.'/captures', ['operationId' => (string) Uuid::uuid7(), 'captureReview' => $review, 'confirmedActual' => true])->assertCreated()->json('capture.eventId');
        $eventPath = $context.'/events/'.$event;
        $original = $this->getJson($eventPath)->assertOk()->json('event');
        $profile = Profile::query()->where('owner_id', $f['owner']->id)->sole();
        $this->patch('/profiles/'.Uuid::fromBytes($profile->id), ['expectedVersion' => 1, 'entries' => [['id' => (string) Uuid::uuid7(), 'text' => 'Changed shared source profile']]])->assertRedirect();
        $this->patch($f['en'], ['expectedVersion' => 4, 'entries' => [['id' => (string) Uuid::uuid7(), 'text' => 'New explicit English publication.']], 'selectedArtifactIds' => [], 'selectedYoutubeIds' => []])->assertRedirect();
        $replacement = $this->upload(PdfFixture::body()."\n\n", 'en');
        $this->putJson($f['en'].'/uploaded-pdf', ['expectedVersion' => 5, 'artifactId' => $replacement])->assertOk();
        $this->putJson($f['en'].'/pdf-downloads', ['expectedVersion' => 3, 'expectedDraftVersion' => 6, 'mode' => 'neither'])->assertOk();
        $newPath = $this->publish($f['en'], 'New confirmed identity');
        $newShare = $this->share($newPath, true);
        $this->admit($f['enShare']);
        $this->getJson('/shared/view')->assertOk()->assertJsonPath('content.displayName', 'Integrated English owner')->assertJsonPath('content.entries.0.text', 'Exact reviewed English.')->assertJsonPath('content.downloads.uploaded.state', 'available');
        $this->get('/shared/pdfs/uploaded/'.$f['enPdf'])->assertOk()->assertStreamedContent(PdfFixture::body());
        $this->get('/shared/pdfs/uploaded/'.$replacement)->assertNotFound();
        $this->admit($newShare);
        $this->getJson('/shared/view')->assertOk()->assertJsonPath('content.entries.0.text', 'New explicit English publication.')->assertJsonPath('content.downloads.uploaded.state', 'disabled')->assertJsonPath('content.downloads.generated.state', 'disabled')->assertJsonCount(0, 'content.youtube');
        $this->get('/shared/pdfs/uploaded/'.$f['enPdf'])->assertNotFound();
        $this->get('/shared/pdfs/uploaded/'.$replacement)->assertNotFound();
        $this->admit($f['deShare']);
        $this->get('/shared/pdfs/uploaded/'.$f['dePdf'])->assertOk()->assertStreamedContent(PdfFixture::body()."\n");
        $this->signedIn($f['owner'])->postJson($f['enPath'].'/withdrawal', ['operationId' => (string) Uuid::uuid7(), 'expectedLiveVersion' => 3, 'confirmed' => true])->assertOk();
        $this->assertSame($original, $this->getJson($eventPath)->assertOk()->json('event'));
        $this->get($eventPath.'/files/'.$f['enPdf'])->assertOk()->assertContent(PdfFixture::body());
        $this->postJson('/media/'.$f['enPdf'].'/retirement', ['expectedVersion' => 2])->assertConflict();
        Auth::forgetGuards();
        $this->flushSession();
        $this->postJson('/shared/access', ['shareToken' => parse_url($f['enShare']['url'], PHP_URL_FRAGMENT), 'password' => self::PASSWORD])->assertUnprocessable();
        $this->admit($newShare);
        $this->getJson('/shared/view')->assertOk();
    }

    public function test_unavailable_generated_language_is_truthful_during_failure_and_deliberate_retry(): void
    {
        $f = $this->fixture();
        $this->putJson($f['de'].'/pdf-downloads', ['expectedVersion' => 2, 'expectedDraftVersion' => 3, 'mode' => 'both'])->assertOk();
        $path = $this->publish($f['de'], 'German retry publication');
        $share = $this->share($path);
        $proof = $this->admit($share);
        $this->getJson('/shared/view')->assertOk()->assertJsonPath('content.downloads.generated.state', 'missing')->assertJsonPath('content.downloads.generated.url', null);
        $this->get('/shared/pdfs/generated/'.$f['generated'])->assertNotFound();
        $during = null;
        $observe = function () use ($proof, &$during) {
            $during = app(PublicationShares::class)->view($proof)['downloads']['generated'];
        };
        app()->instance(PublicationPdfRenderer::class, new class($observe) extends PublicationPdfRenderer
        {
            public function __construct(private \Closure $observe) {}

            public function render(array $inputs): string
            {
                ($this->observe)();
                abort(503, 'Synthetic integrated renderer failure.');
            }
        });
        $this->signedIn($f['owner'])->postJson($path.'/pdfs', ['operationId' => (string) Uuid::uuid7()])->assertStatus(503);
        $this->assertSame(['state' => 'processing', 'url' => null], $during);
        $this->admit($share);
        $this->getJson('/shared/view')->assertOk()->assertJsonPath('content.downloads.generated.state', 'failed')->assertJsonPath('content.downloads.generated.url', null);
        $this->get('/shared/pdfs/uploaded/'.$f['dePdf'])->assertOk()->assertStreamedContent(PdfFixture::body()."\n");
        app()->instance(PublicationPdfRenderer::class, new PublicationPdfRenderer);
        $this->signedIn($f['owner']);
        $generated = $this->postJson($path.'/pdfs', ['operationId' => (string) Uuid::uuid7()])->assertCreated()->json('rendition.artifactId');
        $expected = $this->get($path.'/media/'.$generated)->assertOk()->getContent();
        $this->admit($share);
        $this->getJson('/shared/view')->assertOk()->assertJsonPath('content.locale', 'de')->assertJsonPath('content.downloads.generated.state', 'available');
        $this->get('/shared/pdfs/generated/'.$generated)->assertOk()->assertStreamedContent($expected);
        $this->get('/shared/pdfs/generated/'.$f['generated'])->assertNotFound();
    }
}
