<?php

namespace Tests\Feature;

use App\Models\Profile;
use App\Models\Resume;
use App\Models\User;
use App\Services\PublicationPdfRenderer;
use App\Services\StorageCapacity;
use App\Services\StorageReservations;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;
use Ramsey\Uuid\Uuid;
use Tests\Concerns\AuthenticatesAccounts;
use Tests\TestCase;

class GeneratedPublicationPdfTest extends TestCase
{
    use AuthenticatesAccounts, DatabaseTransactions;

    private function publication(string $mode = 'generated', string $locale = 'de'): array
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
        $this->post('/resumes', ['title' => 'Synthetic résumé', 'locale' => $locale, 'expectedSourceVersion' => $profile->version, 'selectedEntryIds' => []])->assertRedirect();
        $id = (string) Uuid::fromBytes(Resume::query()->where('owner_id', $owner->id)->sole()->id);
        $draft = '/resumes/'.$id.'/drafts/'.$locale;
        $this->patch($draft, ['expectedVersion' => 1, 'entries' => [['id' => (string) Uuid::uuid7(), 'text' => 'Berufserfahrung München — Grüße und Größe.']]])->assertRedirect();
        $this->putJson($draft.'/pdf-downloads', ['expectedVersion' => 1, 'expectedDraftVersion' => 2, 'mode' => $mode])->assertOk();
        $review = $this->getJson($draft.'/publication')->assertOk()->json('candidate');
        $published = $this->postJson($draft.'/publications', ['operationId' => (string) Uuid::uuid7(), 'reviewToken' => $review['reviewToken'], 'confirmed' => true,
            'displayName' => 'Synthetic Müller', 'contactMethod' => 'publication@fixture.invalid'])->assertCreated()->json('publication');

        return [$owner, $draft, '/resumes/'.$id.'/publications/'.$published['id'], $published];
    }

    public function test_owner_generates_a_pdf_from_the_retained_publication_not_the_current_draft(): void
    {
        [$owner, $draft, $path, $publication] = $this->publication();
        $this->patch($draft, ['expectedVersion' => 2, 'entries' => [['id' => (string) Uuid::uuid7(), 'text' => 'Later private draft text.']]])->assertRedirect();
        $pdf = $this->postJson($path.'/pdfs', ['operationId' => (string) Uuid::uuid7()])->assertCreated()->assertJsonPath('rendition.state', 'available')->json('rendition');
        $body = $this->get($path.'/media/'.$pdf['artifactId'])->assertOk()->assertHeader('Cache-Control', 'no-store, private')->getContent();
        $text = $this->extract($body);
        $this->assertStringContainsString('München', $text);
        $this->assertStringContainsString('Synthetic Müller', $text);
        $this->assertStringContainsString('publication@fixture.invalid', $text);
        $this->assertStringNotContainsString('Later private draft', $text);
        $this->assertStringNotContainsString('Private draft preview', $text);
        $shown = $this->getJson($path)->assertOk()->assertJsonPath('publication.generatedPdf.artifactId', $pdf['artifactId'])->json('publication.snapshot');
        $this->assertEquals($publication['snapshot'], $shown);
    }

    private function extract(string $body): string
    {
        $input = tmpfile();
        fwrite($input, $body);
        rewind($input);
        try {
            $process = proc_open(['/usr/bin/pdftotext', '-layout', '-', '-'], [0 => $input, 1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
            $text = stream_get_contents($pipes[1]);
            $error = stream_get_contents($pipes[2]);
            fclose($pipes[1]);
            fclose($pipes[2]);
            $this->assertSame(0, proc_close($process), $error);

            return $text;
        } finally {
            fclose($input);
        }
    }

    public function test_replay_and_new_requests_reuse_the_same_protected_bytes(): void
    {
        [$owner, $draft, $path, $publication] = $this->publication();
        $command = ['operationId' => (string) Uuid::uuid7()];
        $pdf = $this->postJson($path.'/pdfs', $command)->assertCreated()->json('rendition');
        $body = $this->get($path.'/media/'.$pdf['artifactId'])->assertOk()->getContent();
        $this->postJson($path.'/pdfs', $command)->assertOk()->assertJsonPath('rendition.id', $pdf['id']);
        $this->postJson($path.'/pdfs', ['operationId' => (string) Uuid::uuid7()])->assertOk()->assertJsonPath('rendition.id', $pdf['id']);
        $this->assertDatabaseCount('generated_publication_pdfs', 1);
        $this->assertDatabaseCount('storage_reservations', 1);
        $this->assertDatabaseCount('artifacts', 1);
        $this->head($path.'/media/'.$pdf['artifactId'])->assertOk()->assertContent('');
        $this->get($path.'/media/'.$pdf['artifactId'], ['Range' => 'bytes=0-4'])->assertStatus(206)->assertContent('%PDF-');
        DB::table('storage_references')->where('consumer_type', 'publication')->delete();
        $this->postJson('/media/'.$pdf['artifactId'].'/retirement', ['expectedVersion' => 2])->assertConflict();
        $this->get($path.'/media/'.$pdf['artifactId'])->assertContent($body);
        $this->assertDatabaseHas('storage_accounts', ['scope' => 'global', 'reserved_bytes' => 0, 'used_bytes' => strlen($body)]);
        $this->get($path)->assertInertia(fn (Assert $p) => $p->where('publication.generatedPdf.state', 'available')->etc());
    }

    public function test_generated_publication_pdf_cannot_be_relabelled_as_an_uploaded_variant(): void
    {
        [$owner, $draft, $path] = $this->publication();
        $pdf = $this->postJson($path.'/pdfs', ['operationId' => (string) Uuid::uuid7()])->assertCreated()->json('rendition');
        $this->putJson($draft.'/uploaded-pdf', ['expectedVersion' => 2, 'artifactId' => $pdf['artifactId']])->assertUnprocessable();
        $this->get($draft)->assertInertia(fn (Assert $p) => $p->where('draft.version', 2)->has('pdfLibrary.items', 0)->has('uploadedPdf.history', 0)->etc());
        $this->assertDatabaseCount('uploaded_draft_pdfs', 0);
        $this->get($path.'/media/'.$pdf['artifactId'])->assertOk();
    }

    public function test_disabled_modes_and_foreign_or_revoked_authority_cannot_generate(): void
    {
        foreach (['neither', 'uploaded'] as $mode) {
            [$owner, $draft, $path] = $this->publication($mode);
            $this->postJson($path.'/pdfs', ['operationId' => (string) Uuid::uuid7()])->assertConflict();
        }
        [$owner, $draft, $path] = $this->publication('both');
        $command = ['operationId' => (string) Uuid::uuid7()];
        foreach ([User::factory()->create(), User::factory()->administrator()->create()] as $other) {
            $this->signedIn($other, $other->is_admin)->postJson($path.'/pdfs', $command)->assertNotFound();
        }
        $this->signedIn($owner)->postJson($path.'/pdfs', [...$command, 'html' => '<b>not accepted</b>'])->assertUnprocessable();
        $pdf = $this->postJson($path.'/pdfs', $command)->assertCreated()->json('rendition');
        $this->signedIn(User::factory()->create())->get($path.'/media/'.$pdf['artifactId'])->assertNotFound();
        $this->signedIn($owner);
        DB::table('users')->where('id', $owner->id)->update(['session_generation' => 2]);
        $this->postJson($path.'/pdfs', $command)->assertRedirect('/login');
        $this->get($path.'/media/'.$pdf['artifactId'])->assertRedirect('/login');
        $this->assertDatabaseCount('generated_publication_pdfs', 1);
    }

    public function test_render_failure_is_durable_and_an_explicit_new_attempt_can_succeed(): void
    {
        [$owner, $draft, $path] = $this->publication();
        app()->instance(PublicationPdfRenderer::class, new class extends PublicationPdfRenderer
        {
            public function render(array $inputs): string
            {
                abort(503, 'Synthetic publication renderer failure.');
            }
        });
        $command = ['operationId' => (string) Uuid::uuid7()];
        $this->postJson($path.'/pdfs', $command)->assertStatus(503);
        $this->postJson($path.'/pdfs', $command)->assertOk()->assertJsonPath('rendition.state', 'failed');
        $this->assertDatabaseCount('publication_artifacts', 0);
        $this->assertDatabaseHas('storage_accounts', ['scope' => 'global', 'reserved_bytes' => 0, 'used_bytes' => 0]);
        app()->instance(PublicationPdfRenderer::class, new PublicationPdfRenderer);
        $this->post($path.'/pdfs', ['operationId' => (string) Uuid::uuid7()])->assertRedirect($path)->assertSessionHas('status', 'Your publication PDF is ready.');
        $this->assertDatabaseCount('generated_publication_pdfs', 2);
        $this->assertDatabaseCount('publication_artifacts', 1);
        $this->assertDatabaseCount('publication_revisions', 1);
    }

    public function test_pending_attempt_is_not_duplicated_and_changed_operation_target_conflicts(): void
    {
        [$owner, $draft, $path, $publication] = $this->publication();
        $operation = (string) Uuid::uuid7();
        app(StorageReservations::class)->beginPublicationPdf($owner, $this->contextFor($owner), $publication['resumeId'], $publication['id'], $operation);
        $this->postJson($path.'/pdfs', ['operationId' => $operation])->assertOk()->assertJsonPath('rendition.state', 'processing');
        $this->postJson($path.'/pdfs', ['operationId' => (string) Uuid::uuid7()])->assertOk()->assertJsonPath('rendition.state', 'processing');
        $this->assertDatabaseCount('storage_reservations', 1);
        $this->assertDatabaseCount('artifacts', 0);
        $review = $this->getJson($draft.'/publication')->assertOk()->json('candidate');
        $next = $this->postJson($draft.'/publications', ['operationId' => (string) Uuid::uuid7(), 'reviewToken' => $review['reviewToken'], 'confirmed' => true,
            'displayName' => 'Other name', 'contactMethod' => 'other@fixture.invalid'])->assertCreated()->json('publication');
        $this->travel(61)->seconds();
        $this->postJson('/resumes/'.$publication['resumeId'].'/publications/'.$next['id'].'/pdfs', ['operationId' => $operation])->assertConflict();
    }

    public function test_revocation_during_render_prevents_available_result_and_preserves_charge(): void
    {
        [$owner, $draft, $path] = $this->publication();
        app()->instance(PublicationPdfRenderer::class, new class extends PublicationPdfRenderer
        {
            public function render(array $inputs): string
            {
                $body = parent::render($inputs);
                DB::table('users')->update(['session_generation' => 2]);

                return $body;
            }
        });
        $this->postJson($path.'/pdfs', ['operationId' => (string) Uuid::uuid7()])->assertForbidden();
        $this->assertDatabaseHas('generated_publication_pdfs', ['state' => 'failed', 'artifact_id' => null]);
        $this->assertDatabaseCount('publication_artifacts', 0);
        $this->assertDatabaseCount('artifacts', 0);
        $this->assertGreaterThan(0, DB::table('storage_accounts')->where('scope', 'global')->value('reserved_bytes'));
    }

    public function test_capacity_denial_precedes_rendering_and_leaves_no_attempt(): void
    {
        [$owner, $draft, $path] = $this->publication();
        app()->instance(StorageCapacity::class, new class extends StorageCapacity
        {
            public function snapshot(): array
            {
                return ['free' => 1, 'total' => 100 * 1024 ** 3];
            }
        });
        $this->postJson($path.'/pdfs', ['operationId' => (string) Uuid::uuid7()])->assertConflict();
        $this->assertDatabaseCount('generated_publication_pdfs', 0);
        $this->assertDatabaseCount('storage_reservations', 0);
    }

    public function test_untrusted_markup_is_text_and_rendering_runs_outside_the_owning_transaction(): void
    {
        [$owner, $draft, $path, $publication] = $this->publication('generated', 'en');
        $text = '<script>alert(1)</script><img src="file:///run/secrets/app_key">';
        $this->patch($draft, ['expectedVersion' => 2, 'entries' => [['id' => (string) Uuid::uuid7(), 'text' => $text]]])->assertRedirect();
        $review = $this->getJson($draft.'/publication')->assertOk()->json('candidate');
        $next = $this->postJson($draft.'/publications', ['operationId' => (string) Uuid::uuid7(), 'reviewToken' => $review['reviewToken'], 'confirmed' => true,
            'displayName' => 'Literal <b>name</b>', 'contactMethod' => 'literal@fixture.invalid'])->assertCreated()->json('publication');
        $baseline = DB::transactionLevel();
        app()->instance(PublicationPdfRenderer::class, new class($baseline) extends PublicationPdfRenderer
        {
            public function __construct(private int $baseline) {}

            public function render(array $inputs): string
            {
                if (DB::transactionLevel() !== $this->baseline) {
                    throw new \RuntimeException('Renderer held the owning database transaction.');
                }

                return parent::render($inputs);
            }
        });
        $nextPath = '/resumes/'.$publication['resumeId'].'/publications/'.$next['id'];
        $pdf = $this->postJson($nextPath.'/pdfs', ['operationId' => (string) Uuid::uuid7()])->assertCreated()->json('rendition');
        $rendered = $this->extract($this->get($nextPath.'/media/'.$pdf['artifactId'])->assertOk()->getContent());
        $this->assertStringContainsString('<script>alert(1)</script>', $rendered);
        $this->assertStringContainsString('file:///run/secrets/app_key', $rendered);
        $this->assertStringContainsString('Literal <b>name</b>', $rendered);
        $this->assertSame('en', $pdf['locale']);
        $this->get($path.'/media/'.$pdf['artifactId'])->assertNotFound();
    }

    public function test_finish_interruption_does_not_expose_a_partial_publication_pdf(): void
    {
        [$owner, $draft, $path] = $this->publication();
        $fail = true;
        DB::listen(function ($query) use (&$fail) {
            if ($fail && str_starts_with($query->sql, 'insert into `publication_artifacts`')) {
                $fail = false;
                throw new \RuntimeException('Synthetic publication PDF attach interruption.');
            }
        });
        $this->withoutExceptionHandling();
        try {
            $this->postJson($path.'/pdfs', ['operationId' => (string) Uuid::uuid7()]);
            $this->fail('Expected publication PDF attach interruption.');
        } catch (\RuntimeException $exception) {
            $this->assertSame('Synthetic publication PDF attach interruption.', $exception->getMessage());
        }
        $this->assertDatabaseCount('publication_artifacts', 0);
        $this->assertDatabaseHas('generated_publication_pdfs', ['state' => 'failed', 'artifact_id' => null]);
        $this->assertGreaterThan(0, DB::table('storage_accounts')->where('scope', 'global')->value('used_bytes'));
        $artifact = DB::table('artifacts')->sole();
        $this->withExceptionHandling();
        $this->get($path.'/media/'.Uuid::fromBytes($artifact->id))->assertNotFound();
        $this->putJson($draft.'/uploaded-pdf', ['expectedVersion' => 2, 'artifactId' => (string) Uuid::fromBytes($artifact->id)])->assertUnprocessable();
        $this->get($draft)->assertInertia(fn (Assert $p) => $p->has('pdfLibrary.items', 0)->etc());
    }

    public function test_english_and_german_publication_page_flow_preserves_the_last_entry(): void
    {
        foreach (['en', 'de'] as $locale) {
            [$owner, $draft, $path, $publication] = $this->publication('generated', $locale);
            $entries = array_map(fn ($n) => ['id' => (string) Uuid::uuid7(), 'text' => 'Entry '.$n.' '.str_repeat('München Grüße Größe résumé naïve — professional experience. ', 15)], range(1, 24));
            $this->patch($draft, ['expectedVersion' => 2, 'entries' => $entries])->assertRedirect();
            $review = $this->getJson($draft.'/publication')->assertOk()->json('candidate');
            $next = $this->postJson($draft.'/publications', ['operationId' => (string) Uuid::uuid7(), 'reviewToken' => $review['reviewToken'], 'confirmed' => true,
                'displayName' => 'Synthetic Müller', 'contactMethod' => 'publication@fixture.invalid'])->assertCreated()->json('publication');
            $nextPath = '/resumes/'.$publication['resumeId'].'/publications/'.$next['id'];
            $pdf = $this->postJson($nextPath.'/pdfs', ['operationId' => (string) Uuid::uuid7()])->assertCreated()->json('rendition');
            $text = $this->extract($this->get($nextPath.'/media/'.$pdf['artifactId'])->assertOk()->getContent());
            $this->assertGreaterThanOrEqual(5, substr_count($text, "\f"));
            $this->assertStringContainsString('Entry 24', $text);
            $this->assertStringContainsString('München Grüße Größe résumé naïve', $text);
            $this->assertStringContainsString('publication@fixture.invalid', $text);
            $this->assertSame($locale, $pdf['locale']);
        }
    }
}
