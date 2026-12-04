<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\StorageCapacity;
use App\Services\StorageReservations;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Ramsey\Uuid\Uuid;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\Concerns\AuthenticatesAccounts;
use Tests\Concerns\CreatesRecoveryPublication;
use Tests\TestCase;

class PublicationPdfRecoveryTest extends TestCase
{
    use AuthenticatesAccounts, CreatesRecoveryPublication, DatabaseTransactions;

    public function test_legacy_processing_attempt_cannot_be_settled_without_worker_ownership_proof(): void
    {
        $f = $this->recoveryPublication();
        $receipt = app(StorageReservations::class)->beginPublicationPdf($f['owner'], $this->contextFor($f['owner']), $f['resume'], $f['publication'], (string) Uuid::uuid7());
        $this->postJson($f['path'].'/pdfs/'.$receipt['id'].'/recovery')->assertConflict();
        $this->assertDatabaseHas('generated_publication_pdfs', ['state' => 'processing']);
    }

    private function pending(array $f): array
    {
        $worker = app(StorageCapacity::class)->acquirePublicationPdfWorker($f['owner']->getAuthIdentifier(), $f['publication']);
        $operation = (string) Uuid::uuid7();
        $receipt = app(StorageReservations::class)->beginPublicationPdf($f['owner'], $this->contextFor($f['owner']), $f['resume'], $f['publication'], $operation, $worker['identity']);

        return [$worker, $receipt, $operation];
    }

    public function test_quiescent_attempt_is_fenced_once_without_refund_or_automatic_retry(): void
    {
        $f = $this->recoveryPublication();
        [$worker, $receipt, $operation] = $this->pending($f);
        fclose($worker['file']);
        $before = DB::table('storage_accounts')->where('scope', 'global')->sole();
        $this->getJson($f['path'])->assertJsonPath('publication.generatedPdf.recoverySupported', true)->assertJsonMissingPath('publication.generatedPdf.worker_identity');
        $route = $f['path'].'/pdfs/'.$receipt['id'].'/recovery';
        $this->postJson($route)->assertOk()->assertJsonPath('outcome', 'abandoned_preserved')->assertJsonPath('rendition.state', 'failed');
        $this->postJson($route)->assertOk()->assertJsonPath('outcome', 'already_terminal');
        $this->assertDatabaseHas('generated_publication_pdfs', ['state' => 'failed', 'artifact_id' => null, 'worker_token_hash' => null]);
        $this->assertSame((int) $before->reserved_bytes, (int) DB::table('storage_accounts')->where('scope', 'global')->value('reserved_bytes'));
        $this->assertSame(0, DB::table('publication_artifacts')->where('owner_id', $f['owner']->id)->count());
        $this->assertSame(1, DB::table('audit_events')->where('actor_id', $f['owner']->id)->where('event_type', 'resume.publication_pdf_recovered')->count());
        $this->travel(61)->seconds();
        $this->postJson($f['path'].'/pdfs', ['operationId' => $operation])->assertOk()->assertJsonPath('rendition.state', 'failed');
        $this->postJson($f['path'].'/pdfs', ['operationId' => (string) Uuid::uuid7()])->assertCreated()->assertJsonPath('rendition.state', 'available');
        $this->assertSame(2, DB::table('generated_publication_pdfs')->where('owner_id', $f['owner']->id)->count());
        try {
            app(StorageReservations::class)->finishPublicationPdf($f['owner'], $this->contextFor($f['owner']), $receipt, (string) Uuid::uuid7());
            $this->fail('A recovered worker receipt must not attach a late result.');
        } catch (HttpException $exception) {
            $this->assertSame(409, $exception->getStatusCode());
        }
    }

    public function test_live_worker_is_denied_even_after_time_passes(): void
    {
        $f = $this->recoveryPublication();
        [$worker, $receipt] = $this->pending($f);
        try {
            $this->travel(61)->seconds();
            $this->postJson($f['path'].'/pdfs/'.$receipt['id'].'/recovery')->assertStatus(429);
            $this->assertDatabaseHas('generated_publication_pdfs', ['state' => 'processing']);
            $this->assertSame(0, DB::table('audit_events')->where('actor_id', $f['owner']->id)->where('event_type', 'resume.publication_pdf_recovered')->count());
        } finally {
            fclose($worker['file']);
        }
    }

    public function test_missing_replaced_and_symlinked_lock_identity_are_not_accepted(): void
    {
        foreach (['missing', 'replaced', 'symlink'] as $mode) {
            $f = $this->recoveryPublication();
            [$worker, $receipt] = $this->pending($f);
            fclose($worker['file']);
            $files = Storage::disk('local')->files('publication-pdf-workers/'.$f['owner']->getAuthIdentifier());
            $this->assertCount(1, $files);
            $path = Storage::disk('local')->path($files[0]);
            rename($path, $path.'.original');
            if ($mode === 'replaced') {
                file_put_contents($path, '');
            } elseif ($mode === 'symlink') {
                symlink($path.'.original', $path);
            }
            $this->postJson($f['path'].'/pdfs/'.$receipt['id'].'/recovery')->assertConflict();
            $this->assertSame('processing', DB::table('generated_publication_pdfs')->where('id', Uuid::fromString($receipt['id'])->getBytes())->value('state'));
            $this->assertSame('', file_get_contents($path.'.original'));
        }
    }

    public function test_authority_scope_and_input_allowlist_are_enforced(): void
    {
        $f = $this->recoveryPublication();
        [$worker, $receipt] = $this->pending($f);
        fclose($worker['file']);
        $route = $f['path'].'/pdfs/'.$receipt['id'].'/recovery';
        foreach ([User::factory()->create(), User::factory()->administrator()->create()] as $other) {
            $this->signedIn($other, $other->is_admin)->postJson($route)->assertNotFound();
        }
        $this->signedIn($f['owner']);
        $this->postJson($route, ['force' => true])->assertUnprocessable();
        $this->postJson($f['path'].'/pdfs/'.Uuid::uuid7().'/recovery')->assertNotFound();
        DB::table('users')->where('id', $f['owner']->id)->update(['session_generation' => 2]);
        $this->postJson($route)->assertRedirect('/login');
        $this->assertDatabaseHas('generated_publication_pdfs', ['state' => 'processing']);
    }

    public function test_available_result_and_normal_form_recovery_preserve_saved_outcomes(): void
    {
        $f = $this->recoveryPublication();
        [$worker, $receipt] = $this->pending($f);
        fclose($worker['file']);
        $this->post($f['path'].'/pdfs/'.$receipt['id'].'/recovery')->assertRedirect($f['path'])->assertSessionHas('status');
        $this->travel(61)->seconds();
        $pdf = $this->postJson($f['path'].'/pdfs', ['operationId' => (string) Uuid::uuid7()])->assertCreated()->json('rendition');
        $body = $this->get($f['path'].'/media/'.$pdf['artifactId'])->assertOk()->getContent();
        $this->postJson($f['path'].'/pdfs/'.$pdf['id'].'/recovery')->assertOk()->assertJsonPath('outcome', 'already_terminal')->assertJsonPath('rendition.state', 'available');
        $this->get($f['path'].'/media/'.$pdf['artifactId'])->assertContent($body);
        $this->assertSame(1, DB::table('publication_artifacts')->where('owner_id', $f['owner']->id)->count());
    }

    public function test_recovery_transaction_rolls_back_on_audit_failure(): void
    {
        $f = $this->recoveryPublication();
        [$worker, $receipt] = $this->pending($f);
        fclose($worker['file']);
        $fail = true;
        DB::listen(function ($query) use (&$fail) {
            if ($fail && str_starts_with($query->sql, 'insert into `audit_events`') && in_array('resume.publication_pdf_recovered', $query->bindings, true)) {
                $fail = false;
                throw new \RuntimeException('Synthetic recovery audit interruption.');
            }
        });
        try {
            app(StorageReservations::class)->recoverPublicationPdf($f['owner'], $this->contextFor($f['owner']), $f['resume'], $f['publication'], $receipt['id']);
            $this->fail('Expected interrupted recovery transaction.');
        } catch (\RuntimeException $exception) {
            $this->assertSame('Synthetic recovery audit interruption.', $exception->getMessage());
        }
        $this->assertDatabaseHas('generated_publication_pdfs', ['state' => 'processing']);
        $this->postJson($f['path'].'/pdfs/'.$receipt['id'].'/recovery')->assertOk()->assertJsonPath('outcome', 'abandoned_preserved');
        $this->assertSame(1, DB::table('audit_events')->where('actor_id', $f['owner']->id)->where('event_type', 'resume.publication_pdf_recovered')->count());
    }
}
