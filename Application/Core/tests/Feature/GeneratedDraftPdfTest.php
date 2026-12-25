<?php

namespace Tests\Feature;

use App\Models\GeneratedDraftPdf;
use App\Models\Profile;
use App\Models\Resume;
use App\Models\ResumeDraft;
use App\Models\User;
use App\Services\DraftPdfRenderer;
use App\Services\StorageCapacity;
use App\Services\StorageReservations;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;
use Ramsey\Uuid\Uuid;
use Tests\Concerns\AuthenticatesAccounts;
use Tests\TestCase;

class GeneratedDraftPdfTest extends TestCase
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

    private function draft(string $locale = 'en'): array
    {
        $owner = User::factory()->create();
        $this->signedIn($owner);
        $profile = Profile::query()->where('owner_id', $owner->id)->sole();
        $this->post('/resumes', ['title' => 'Synthetic résumé — Müller', 'locale' => $locale, 'expectedSourceVersion' => $profile->version, 'selectedEntryIds' => []])->assertRedirect();
        $id = (string) Uuid::fromBytes(Resume::query()->where('owner_id', $owner->id)->sole()->id);
        $path = '/resumes/'.$id.'/drafts/'.$locale;
        $this->patch($path, ['expectedVersion' => 1, 'entries' => [['id' => (string) Uuid::uuid7(), 'text' => 'Berufserfahrung: München, Grüße und Größe.']]])->assertRedirect();

        return [$owner, $path];
    }

    public function test_owner_can_generate_one_private_immutable_saved_language_draft_pdf(): void
    {
        [$owner, $path] = $this->draft('de');
        $result = $this->generate($path);
        $this->assertSame('de', $result['locale']);
        $body = $this->get('/media/'.$result['artifactId'].'/content')->assertOk()->assertHeader('Cache-Control', 'no-store, private')->assertHeader('X-Content-Type-Options', 'nosniff')->getContent();
        $this->assertStringContainsString('München, Grüße und Größe.', $this->extract($body));
        $this->assertStringContainsString('Private draft preview', $this->extract($body));
        $this->head('/media/'.$result['artifactId'].'/content')->assertOk()->assertContent('');
        $this->get('/media/'.$result['artifactId'].'/content', ['Range' => 'bytes=0-4'])->assertStatus(206)->assertContent('%PDF-');
        $this->get('/storage/'.$result['artifactId'])->assertNotFound();
        $this->assertDatabaseHas('storage_accounts', ['scope' => 'global', 'used_bytes' => strlen($body), 'reserved_bytes' => 0]);
        $this->assertDatabaseHas('storage_references', ['consumer_type' => 'rendition', 'consumer_id' => Uuid::fromString($result['id'])->getBytes()]);
        $this->postJson('/media/'.$result['artifactId'].'/retirement', ['expectedVersion' => 2])->assertConflict();
        DB::table('storage_references')->where('consumer_type', 'rendition')->where('consumer_id', Uuid::fromString($result['id'])->getBytes())->delete();
        $this->postJson('/media/'.$result['artifactId'].'/retirement', ['expectedVersion' => 2])->assertConflict();
        $this->get('/media/'.$result['artifactId'].'/content')->assertContent($body);
        $this->assertSame(1, (int) Profile::query()->where('owner_id', $owner->id)->sole()->version);
        $this->assertSame(0, DB::table('audit_events')->where('event_type', 'like', '%publish%')->count());
    }

    private function generate(string $path, ?string $operation = null, int $version = 2): array
    {
        return $this->postJson($path.'/pdfs', ['expectedVersion' => $version, 'operationId' => $operation ?? (string) Uuid::uuid7()])
            ->assertCreated()->assertJsonPath('rendition.state', 'available')->assertJsonPath('rendition.sourceVersion', $version)
            ->assertJsonMissingPath('rendition.inputs_json')->assertJsonMissingPath('rendition.worker_token_hash')->json('rendition');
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

    public function test_trash_waits_for_unfinished_generation_and_preserves_receipt(): void
    {
        [$owner, $path] = $this->draft();
        $id = explode('/', $path)[2];
        $context = $this->contextFor($owner);
        $reservations = app(StorageReservations::class);
        $receipt = $reservations->beginDraftPdf($owner, $context, $id, 'en', 2, (string) Uuid::uuid7());
        $this->get($path)->assertInertia(fn (Assert $p) => $p->where('canTrash', false));
        $command = ['expectedVersion' => 2, 'trashed' => true, 'confirmed' => true];
        $this->patchJson($path.'/trash', $command)->assertConflict();
        $this->assertDatabaseHas('generated_draft_pdfs', ['owner_id' => $owner->id, 'state' => 'processing']);
        $reservations->finishDraftPdf($owner, null, $receipt, null);
        $reservations->release($owner, $context, $receipt['reservationId']);
        $this->patchJson($path.'/trash', $command)->assertOk()->assertJsonPath('draft.version', 3);
        $this->assertDatabaseHas('generated_draft_pdfs', ['owner_id' => $owner->id, 'state' => 'failed']);
        $this->patchJson($path.'/trash', [...$command, 'expectedVersion' => 3, 'trashed' => false])->assertOk();
        $this->get($path)->assertInertia(fn (Assert $p) => $p->where('draft.version', 4)->where('renditions.0.state', 'failed'));
    }

    public function test_replay_does_not_render_or_charge_again_and_old_version_bytes_do_not_change(): void
    {
        [$owner, $path] = $this->draft();
        $operation = (string) Uuid::uuid7();
        $first = $this->generate($path, $operation);
        $body = $this->get('/media/'.$first['artifactId'].'/content')->getContent();
        $this->postJson($path.'/pdfs', ['expectedVersion' => 2, 'operationId' => $operation])->assertOk()->assertJsonPath('rendition.id', $first['id']);
        $this->assertDatabaseCount('generated_draft_pdfs', 1);
        $this->assertDatabaseCount('artifacts', 1);
        $this->patch($path, ['expectedVersion' => 2, 'entries' => [['id' => (string) Uuid::uuid7(), 'text' => 'New independent saved version.']]])->assertRedirect();
        $this->postJson($path.'/pdfs', ['expectedVersion' => 2, 'operationId' => (string) Uuid::uuid7()])->assertConflict();
        $this->postJson($path.'/pdfs', ['expectedVersion' => 3, 'operationId' => $operation])->assertConflict();
        $second = $this->generate($path, version: 3);
        $this->get('/media/'.$first['artifactId'].'/content')->assertContent($body);
        $secondBody = $this->get('/media/'.$second['artifactId'].'/content')->getContent();
        $this->assertStringContainsString('New independent saved version.', $this->extract($secondBody));
        $this->assertStringNotContainsString('Berufserfahrung', $this->extract($secondBody));
        $this->assertNotSame($first['artifactId'], $second['artifactId']);
        $this->get($path)->assertInertia(fn (Assert $p) => $p->has('renditions', 2)->where('renditions.0.sourceVersion', 3)->where('renditions.1.sourceVersion', 2)->etc());
    }

    public function test_foreign_administrator_missing_language_and_revoked_session_cannot_generate_or_retrieve(): void
    {
        [$owner, $path] = $this->draft();
        $result = $this->generate($path);
        $payload = ['expectedVersion' => 2, 'operationId' => (string) Uuid::uuid7()];
        $this->postJson(substr($path, 0, -2).'de/pdfs', $payload)->assertNotFound();
        foreach ([User::factory()->create(), User::factory()->administrator()->create()] as $other) {
            $this->signedIn($other, $other->is_admin)->postJson($path.'/pdfs', $payload)->assertNotFound();
            $this->get('/media/'.$result['artifactId'].'/content')->assertNotFound();
        }
        $this->signedIn($owner);
        DB::table('users')->where('id', $owner->id)->update(['session_generation' => 2]);
        $this->postJson($path.'/pdfs', $payload)->assertRedirect('/login');
        $this->get('/media/'.$result['artifactId'].'/content')->assertRedirect('/login');
        $this->assertDatabaseCount('generated_draft_pdfs', 1);
    }

    public function test_renderer_failure_has_durable_failed_result_preserves_previous_pdf_and_releases_unwritten_reservation(): void
    {
        [$owner, $path] = $this->draft();
        $first = $this->generate($path);
        app()->instance(DraftPdfRenderer::class, new class extends DraftPdfRenderer
        {
            public function render(array $inputs): string
            {
                abort(503, 'Synthetic bounded renderer failure.');
            }
        });
        $operation = (string) Uuid::uuid7();
        $this->postJson($path.'/pdfs', ['expectedVersion' => 2, 'operationId' => $operation])->assertStatus(503);
        $this->postJson($path.'/pdfs', ['expectedVersion' => 2, 'operationId' => $operation])->assertOk()->assertJsonPath('rendition.state', 'failed');
        $this->get('/media/'.$first['artifactId'].'/content')->assertOk();
        $this->assertDatabaseHas('generated_draft_pdfs', ['state' => 'failed', 'artifact_id' => null, 'worker_token_hash' => null]);
        $this->assertDatabaseHas('storage_accounts', ['scope' => 'global', 'reserved_bytes' => 0]);
        $this->assertDatabaseCount('artifacts', 1);
    }

    public function test_markup_is_literal_text_and_draft_change_during_render_cannot_relabel_the_snapshot(): void
    {
        [$owner, $path] = $this->draft();
        $malicious = '<script type="text/php">echo "EXECUTED";</script><img src="file:///run/secrets/app_key">';
        $this->patch($path, ['expectedVersion' => 2, 'entries' => [['id' => (string) Uuid::uuid7(), 'text' => $malicious]]])->assertRedirect();
        app()->instance(DraftPdfRenderer::class, new class extends DraftPdfRenderer
        {
            public function render(array $inputs): string
            {
                $body = parent::render($inputs);
                $draft = ResumeDraft::query()->sole();
                $draft->forceFill(['version' => 4, 'content_json' => ['entries' => [['id' => (string) Uuid::uuid7(), 'text' => 'Later content must not enter this output.']], 'sourceEntries' => []]])->save();

                return $body;
            }
        });
        $result = $this->generate($path, version: 3);
        $text = $this->extract($this->get('/media/'.$result['artifactId'].'/content')->getContent());
        $this->assertStringContainsString('<script', $text);
        $this->assertStringContainsString('file:///run/secrets/app_key', $text);
        $this->assertStringNotContainsString('Later content', $text);
        $this->assertSame(3, GeneratedDraftPdf::query()->sole()->inputs_json['version']);
        $this->get($path)->assertInertia(fn (Assert $p) => $p->where('draft.version', 4)->where('renditions.0.sourceVersion', 3)->etc());
    }

    public function test_long_english_and_german_sources_keep_accents_and_the_last_entry_across_ten_or_more_pages(): void
    {
        foreach (['en', 'de'] as $locale) {
            [$owner, $path] = $this->draft($locale);
            $entries = [];
            for ($n = 1; $n <= 50; $n++) {
                $entries[] = ['id' => (string) Uuid::uuid7(), 'text' => 'Entry '.$n.' '.str_repeat('München Grüße Größe résumé naïve — engineering experience and professional results. ', 14)];
            }
            $this->patch($path, ['expectedVersion' => 2, 'entries' => $entries])->assertRedirect();
            $result = $this->generate($path, version: 3);
            $text = $this->extract($this->get('/media/'.$result['artifactId'].'/content')->assertOk()->getContent());
            $this->assertGreaterThanOrEqual(10, substr_count($text, "\f"));
            $this->assertStringContainsString('Entry 50', $text);
            $this->assertStringContainsString('résumé naïve', $text);
            $this->assertStringContainsString('München Grüße Größe', $text);
            $this->assertSame($locale, $result['locale']);
        }
    }

    public function test_capacity_denial_precedes_rendering_and_does_not_create_an_attempt(): void
    {
        [$owner, $path] = $this->draft();
        app()->instance(StorageCapacity::class, new class extends StorageCapacity
        {
            public function snapshot(): array
            {
                return ['free' => 1, 'total' => 100 * 1024 ** 3];
            }
        });
        $this->postJson($path.'/pdfs', ['expectedVersion' => 2, 'operationId' => (string) Uuid::uuid7()])->assertConflict();
        $this->assertDatabaseCount('generated_draft_pdfs', 0);
        $this->assertDatabaseCount('storage_reservations', 0);
    }

    public function test_revocation_during_render_cannot_create_an_available_pdf_or_unconditionally_refund(): void
    {
        [$owner, $path] = $this->draft();
        app()->instance(DraftPdfRenderer::class, new class extends DraftPdfRenderer
        {
            public function render(array $inputs): string
            {
                $body = parent::render($inputs);
                DB::table('users')->update(['session_generation' => 2]);

                return $body;
            }
        });
        $this->postJson($path.'/pdfs', ['expectedVersion' => 2, 'operationId' => (string) Uuid::uuid7()])->assertForbidden();
        $this->assertDatabaseHas('generated_draft_pdfs', ['state' => 'failed', 'artifact_id' => null]);
        $this->assertDatabaseCount('artifacts', 0);
        $row = DB::table('storage_reservations')->sole();
        $this->assertDatabaseHas('storage_accounts', ['scope' => 'global', 'reserved_bytes' => $row->bytes]);
        $this->signedIn($owner->fresh())->deleteJson('/account/storage-reservations/'.(string) Uuid::fromBytes($row->id))->assertOk();
        $this->assertDatabaseHas('storage_accounts', ['scope' => 'global', 'reserved_bytes' => 0]);
    }

    public function test_real_renderer_resource_failure_is_explicit_and_a_later_small_draft_can_succeed(): void
    {
        [$owner, $path] = $this->draft();
        $entries = array_map(fn () => ['id' => (string) Uuid::uuid7(), 'text' => str_repeat('Long bounded content. ', 90)], range(1, 100));
        $this->patch($path, ['expectedVersion' => 2, 'entries' => $entries])->assertRedirect();
        $this->postJson($path.'/pdfs', ['expectedVersion' => 3, 'operationId' => (string) Uuid::uuid7()])->assertStatus(503);
        $this->assertDatabaseHas('generated_draft_pdfs', ['state' => 'failed', 'artifact_id' => null]);
        $this->assertDatabaseHas('storage_accounts', ['scope' => 'global', 'reserved_bytes' => 0, 'used_bytes' => 0]);
        $this->patch($path, ['expectedVersion' => 3, 'entries' => []])->assertRedirect();
        $this->generate($path, version: 4);
    }

    public function test_html_submission_without_referer_returns_to_the_owned_draft_on_success_and_failure(): void
    {
        [$owner, $path] = $this->draft();
        $this->post($path.'/pdfs', ['expectedVersion' => 2, 'operationId' => (string) Uuid::uuid7()])
            ->assertRedirect($path)->assertSessionHas('status', 'Your private draft PDF is ready.');
        app()->instance(DraftPdfRenderer::class, new class extends DraftPdfRenderer
        {
            public function render(array $inputs): string
            {
                abort(503, 'Synthetic renderer failure.');
            }
        });
        $this->post($path.'/pdfs', ['expectedVersion' => 2, 'operationId' => (string) Uuid::uuid7()])
            ->assertRedirect($path)->assertSessionHasErrors('pdf');
    }
}
