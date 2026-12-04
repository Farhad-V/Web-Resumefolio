<?php

namespace Tests\Feature;

use App\Models\Artifact;
use App\Models\User;
use App\Services\ResumeDrafts;
use App\Services\StorageCapacity;
use App\Services\StorageReservations;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia;
use Ramsey\Uuid\Uuid;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\Concerns\AuthenticatesAccounts;
use Tests\Concerns\CreatesRecoveryPublication;
use Tests\Support\PdfFixture;
use Tests\TestCase;

class PublicationPdfReconciliationTest extends TestCase
{
    use AuthenticatesAccounts, CreatesRecoveryPublication, DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutMiddleware(ThrottleRequests::class);
    }

    private function pending(): array
    {
        $f = $this->recoveryPublication();
        $receipt = app(StorageReservations::class)->beginPublicationPdf($f['owner'], $this->contextFor($f['owner']), $f['resume'], $f['publication'], (string) Uuid::uuid7());

        return [...$f, 'receipt' => $receipt, 'route' => $f['path'].'/pdfs/'.$receipt['id'].'/reconciliation'];
    }

    private function command(array $f): array
    {
        $preview = $this->getJson($f['route'])->assertOk()->json();

        return ['operationId' => $preview['operationId'], 'reviewToken' => $preview['reviewToken'], 'confirmed' => true];
    }

    private function received(array $f): array
    {
        $body = PdfFixture::body();

        return $this->call('PUT', '/account/storage-reservations/'.$f['receipt']['reservationId'].'/content', [], [], [], ['CONTENT_TYPE' => 'application/octet-stream', 'HTTP_ACCEPT' => 'application/json', 'CONTENT_LENGTH' => (string) strlen($body)], $body)->assertOk()->json('reservation');
    }

    public function test_supported_legacy_attempt_can_be_reviewed_fenced_and_released_without_duplicate_refund(): void
    {
        $this->withoutMiddleware(ThrottleRequests::class);
        $f = $this->recoveryPublication();
        $receipt = app(StorageReservations::class)->beginPublicationPdf($f['owner'], $this->contextFor($f['owner']), $f['resume'], $f['publication'], (string) Uuid::uuid7());
        $path = $f['path'].'/pdfs/'.$receipt['id'];
        $this->postJson($path.'/recovery')->assertConflict();
        $before = DB::table('storage_accounts')->where('scope', 'global')->sole();
        $row = DB::table('storage_reservations')->where('owner_id', $f['owner']->id)->sole();
        $preview = $this->getJson($path.'/reconciliation')->assertOk()->assertJsonPath('outcome', 'eligible_unadmitted')->json();
        $command = ['operationId' => $preview['operationId'], 'reviewToken' => $preview['reviewToken'], 'confirmed' => true];
        $this->postJson($path.'/reconciliation', $command)->assertOk()->assertJsonPath('outcome', 'released')->assertJsonPath('rendition.state', 'failed')->assertJsonPath('reservation.state', 'released');
        $this->postJson($path.'/reconciliation', $command)->assertOk()->assertJsonPath('outcome', 'released');
        $after = DB::table('storage_accounts')->where('scope', 'global')->sole();
        $this->assertSame((int) $before->reserved_bytes - (int) $row->bytes, (int) $after->reserved_bytes);
        $this->assertSame((int) $before->used_bytes, (int) $after->used_bytes);
        $this->assertFalse(Storage::disk('local')->exists('reservations/'.$receipt['reservationId'].'/payload'));
        $this->assertSame(1, DB::table('audit_events')->where('actor_id', $f['owner']->id)->where('event_type', 'storage.released')->count());
        $this->call('PUT', '/account/storage-reservations/'.$receipt['reservationId'].'/content', [], [], [], ['CONTENT_TYPE' => 'application/octet-stream', 'HTTP_ACCEPT' => 'application/json', 'CONTENT_LENGTH' => '1'], 'x')->assertConflict();
    }

    public function test_live_physical_processing_or_receiving_is_held_even_if_the_ticket_is_expired(): void
    {
        $f = $this->pending();
        DB::table('storage_reservations')->where('owner_id', $f['owner']->id)->update(['expires_at' => now()->subHour()]);
        $capacity = app(StorageCapacity::class);
        foreach (['acquirePdfProcessor', 'acquireReceiver'] as $method) {
            $slot = $capacity->$method();
            try {
                $this->getJson($f['route'])->assertStatus(429);
                $this->assertSame(0, DB::table('publication_pdf_reconciliations')->where('owner_id', $f['owner']->id)->count());
                $this->assertDatabaseHas('generated_publication_pdfs', ['owner_id' => $f['owner']->id, 'state' => 'processing']);
            } finally {
                fclose($slot);
            }
        }
        $this->getJson($f['route'])->assertOk()->assertJsonPath('outcome', 'eligible_unadmitted');
    }

    public function test_unknown_producer_or_changed_captured_input_remains_held_without_new_ownership_claim(): void
    {
        $f = $this->pending();
        $id = Uuid::fromString($f['receipt']['id'])->getBytes();
        $original = DB::table('generated_publication_pdfs')->where('id', $id)->sole();
        foreach ([['renderer' => 'unknown/producer-v9'], ['renderer' => $original->renderer, 'input_sha256' => random_bytes(32)]] as $change) {
            DB::table('generated_publication_pdfs')->where('id', $id)->update($change);
            $this->getJson($f['route'])->assertOk()->assertJsonPath('outcome', 'held_producer')->assertJsonPath('reviewToken', null);
            $this->postJson($f['route'], ['operationId' => (string) Uuid::uuid7(), 'reviewToken' => str_repeat('0', 64), 'confirmed' => true])->assertConflict();
        }
        $this->assertDatabaseHas('generated_publication_pdfs', ['id' => $id, 'state' => 'processing']);
        $this->assertSame(0, DB::table('publication_pdf_reconciliations')->where('owner_id', $f['owner']->id)->count());
    }

    public function test_stale_review_conflicts_and_current_review_releases_only_attributed_unadmitted_bytes(): void
    {
        $f = $this->pending();
        $old = $this->command($f);
        $ticket = $this->received($f);
        $this->postJson($f['route'], $old)->assertConflict();
        $sentinel = 'reconciliation-test-sentinel.txt';
        Storage::disk('local')->put($sentinel, 'Unrelated retained material');
        $before = DB::table('storage_accounts')->where('scope', 'global')->sole();
        $command = $this->command($f);
        $this->postJson($f['route'], $command)->assertOk()->assertJsonPath('outcome', 'released');
        $this->postJson($f['route'], [...$command, 'reviewToken' => str_repeat('0', 64)])->assertConflict();
        $this->postJson($f['route'], $command)->assertOk();
        $after = DB::table('storage_accounts')->where('scope', 'global')->sole();
        $this->assertSame((int) $before->used_bytes - (int) $ticket['materializedBytes'], (int) $after->used_bytes);
        $this->assertSame((int) $before->reserved_bytes, (int) $after->reserved_bytes);
        $this->assertSame('Unrelated retained material', Storage::disk('local')->get($sentinel));
        $this->assertFalse(Storage::disk('local')->exists('reservations/'.$ticket['id'].'/payload'));
    }

    public function test_replaced_canonical_payload_is_held_and_both_original_and_unknown_bytes_are_preserved(): void
    {
        $f = $this->pending();
        $this->received($f);
        $command = $this->command($f);
        $path = 'reservations/'.$f['receipt']['reservationId'].'/payload';
        Storage::disk('local')->move($path, $path.'.original');
        Storage::disk('local')->put($path, 'Unknown replacement bytes');
        $before = DB::table('storage_accounts')->where('scope', 'global')->sole();
        $this->getJson($f['route'])->assertOk()->assertJsonPath('outcome', 'held_unproven_payload');
        $this->postJson($f['route'], $command)->assertConflict();
        $this->assertSame('Unknown replacement bytes', Storage::disk('local')->get($path));
        $this->assertSame(PdfFixture::body(), Storage::disk('local')->get($path.'.original'));
        $this->assertSame((int) $before->used_bytes, (int) DB::table('storage_accounts')->where('scope', 'global')->value('used_bytes'));
        $this->assertDatabaseHas('generated_publication_pdfs', ['owner_id' => $f['owner']->id, 'state' => 'processing']);
    }

    public function test_admitted_orphan_is_preserved_then_can_be_separately_retired_without_late_attachment(): void
    {
        $f = $this->pending();
        $ticket = $this->received($f);
        $artifact = $this->postJson('/media/pdfs', ['reservationId' => $ticket['id'], 'expectedVersion' => $ticket['version'], 'name' => 'synthetic-orphan.pdf', 'locale' => 'en'])->assertCreated()->json('artifact');
        $before = DB::table('storage_accounts')->where('scope', 'global')->sole();
        $command = $this->command($f);
        $this->postJson($f['route'], $command)->assertOk()->assertJsonPath('outcome', 'orphan_preserved')->assertJsonPath('artifact.id', $artifact['id'])->assertJsonPath('artifact.state', 'usable');
        $this->get('/media/'.$artifact['id'].'/content')->assertOk()->assertContent(PdfFixture::body());
        $this->assertSame((int) $before->used_bytes, (int) DB::table('storage_accounts')->where('scope', 'global')->value('used_bytes'));
        try {
            app(StorageReservations::class)->finishPublicationPdf($f['owner'], $this->contextFor($f['owner']), $f['receipt'], $artifact['id']);
            $this->fail('A fenced generator cannot attach its old artifact.');
        } catch (HttpException $error) {
            $this->assertSame(409, $error->getStatusCode());
        }
        $this->postJson('/media/'.$artifact['id'].'/retirement', ['expectedVersion' => $artifact['version']])->assertOk()->assertJsonPath('outcome', 'deleted');
        $this->postJson('/media/'.$artifact['id'].'/retirement', ['expectedVersion' => $artifact['version']])->assertOk();
        $this->postJson($f['route'], $command)->assertOk()->assertJsonPath('artifact.state', 'deleted');
        $this->assertSame((int) $before->used_bytes - strlen(PdfFixture::body()), (int) DB::table('storage_accounts')->where('scope', 'global')->value('used_bytes'));
    }

    public function test_preparing_admission_is_fenced_and_cannot_later_become_usable(): void
    {
        $f = $this->pending();
        $ticket = $this->received($f);
        $storage = app(StorageReservations::class);
        $receipt = $storage->beginPdf($f['owner'], $this->contextFor($f['owner']), $ticket['id'], $ticket['version'], 'synthetic-staged.pdf', 'en');
        $command = $this->command($f);
        $this->postJson($f['route'], $command)->assertOk()->assertJsonPath('outcome', 'orphan_preserved')->assertJsonPath('artifact.state', 'failed');
        $this->assertDatabaseHas('pdf_admissions', ['artifact_id' => Uuid::fromString($receipt['artifactId'])->getBytes(), 'state' => 'failed', 'worker_token_hash' => null]);
        try {
            $storage->finishPdf($f['owner'], $this->contextFor($f['owner']), $receipt, true);
            $this->fail('A fenced admission cannot finish.');
        } catch (HttpException $error) {
            $this->assertSame(409, $error->getStatusCode());
        }
        $artifact = Artifact::query()->findOrFail(Uuid::fromString($receipt['artifactId'])->getBytes());
        $this->postJson('/media/'.$receipt['artifactId'].'/retirement', ['expectedVersion' => $artifact->version])->assertOk()->assertJsonPath('outcome', 'deleted');
    }

    public function test_consumer_associations_hold_an_orphan_even_after_projection_loss(): void
    {
        $f = $this->pending();
        $ticket = $this->received($f);
        $artifact = $this->postJson('/media/pdfs', ['reservationId' => $ticket['id'], 'expectedVersion' => $ticket['version'], 'name' => 'synthetic-selected.pdf', 'locale' => 'en'])->assertCreated()->json('artifact');
        $command = $this->command($f);
        app(ResumeDrafts::class)->save($f['owner'], $f['resume'], 'en', 2, [['id' => (string) Uuid::uuid7(), 'text' => 'Retained selected material.']], $this->contextFor($f['owner']), [$artifact['id']], []);
        DB::table('storage_references')->where('owner_id', $f['owner']->id)->delete();
        DB::table('storage_reservations')->where('owner_id', $f['owner']->id)->update(['state' => 'finalized']);
        $this->getJson($f['route'])->assertOk()->assertJsonPath('outcome', 'held_reference');
        $this->postJson($f['route'], $command)->assertConflict();
        $this->assertDatabaseHas('artifacts', ['id' => Uuid::fromString($artifact['id'])->getBytes(), 'state' => 'usable']);
        $this->assertSame(0, DB::table('publication_pdf_reconciliations')->where('owner_id', $f['owner']->id)->count());
    }

    public function test_owner_scope_administrator_and_revoked_session_rules_apply_before_reconciliation(): void
    {
        $f = $this->pending();
        $command = $this->command($f);
        foreach ([User::factory()->create(), User::factory()->administrator()->create()] as $other) {
            $this->signedIn($other, true);
            $this->getJson($f['route'])->assertNotFound();
            $this->postJson($f['route'], $command)->assertNotFound();
        }
        $this->signedIn($f['owner']);
        DB::table('users')->where('id', $f['owner']->id)->increment('session_generation');
        $this->post($f['route'], $command)->assertRedirect('/login');
        $this->assertDatabaseHas('generated_publication_pdfs', ['owner_id' => $f['owner']->id, 'state' => 'processing']);
    }

    public function test_unlink_followed_by_sql_failure_keeps_durable_fence_and_charges_until_exact_retry(): void
    {
        $f = $this->pending();
        $ticket = $this->received($f);
        $command = $this->command($f);
        $before = DB::table('storage_accounts')->where('scope', 'global')->sole();
        $inject = true;
        DB::listen(function ($query) use (&$inject) {
            if ($inject && str_starts_with($query->sql, 'insert into `audit_events`') && in_array('storage.released', $query->bindings, true)) {
                $inject = false;
                throw new \RuntimeException('Synthetic cleanup SQL failure.');
            }
        });
        try {
            app(StorageReservations::class)->reconcilePublicationPdf($f['owner'], $this->contextFor($f['owner']), $f['resume'], $f['publication'], $f['receipt']['id'], $command);
            $this->fail('The cleanup failure must propagate.');
        } catch (\RuntimeException $error) {
            $this->assertSame('Synthetic cleanup SQL failure.', $error->getMessage());
        }
        $this->assertFalse(Storage::disk('local')->exists('reservations/'.$ticket['id'].'/payload'));
        $this->assertDatabaseHas('storage_reservations', ['id' => Uuid::fromString($ticket['id'])->getBytes(), 'state' => 'uncertain', 'cleanup_requested' => true]);
        $this->assertDatabaseHas('publication_pdf_reconciliations', ['owner_id' => $f['owner']->id, 'phase' => 'fenced']);
        $this->assertSame((int) $before->used_bytes, (int) DB::table('storage_accounts')->where('scope', 'global')->value('used_bytes'));
        $reloaded = $this->getJson($f['route'])->assertOk()->assertJsonPath('outcome', 'cleanup_pending')->json();
        $this->assertSame($command['operationId'], $reloaded['operationId']);
        $this->assertSame($command['reviewToken'], $reloaded['reviewToken']);
        $this->postJson($f['route'], $command)->assertOk()->assertJsonPath('outcome', 'released');
        $this->postJson($f['route'], $command)->assertOk();
        $this->assertSame((int) $before->used_bytes - (int) $ticket['materializedBytes'], (int) DB::table('storage_accounts')->where('scope', 'global')->value('used_bytes'));
        $this->assertSame(1, DB::table('audit_events')->where('actor_id', $f['owner']->id)->where('event_type', 'storage.released')->count());
    }

    public function test_available_historical_pdf_cannot_be_reconciled_even_after_reference_marker_loss(): void
    {
        $f = $this->recoveryPublication();
        $pdf = $this->postJson($f['path'].'/pdfs', ['operationId' => (string) Uuid::uuid7()])->assertCreated()->json('rendition');
        $original = $this->get($f['path'].'/media/'.$pdf['artifactId'])->assertOk()->getContent();
        DB::table('storage_references')->where('owner_id', $f['owner']->id)->delete();
        $route = $f['path'].'/pdfs/'.$pdf['id'].'/reconciliation';
        $this->getJson($route)->assertOk()->assertJsonPath('outcome', 'held_history')->assertJsonPath('reviewToken', null);
        $this->postJson($route, ['operationId' => (string) Uuid::uuid7(), 'reviewToken' => str_repeat('0', 64), 'confirmed' => true])->assertConflict();
        $this->get($f['path'].'/media/'.$pdf['artifactId'])->assertOk()->assertContent($original);
        $this->assertDatabaseHas('generated_publication_pdfs', ['owner_id' => $f['owner']->id, 'state' => 'available']);
    }

    public function test_fence_audit_failure_rolls_back_receipt_producer_and_cleanup_intent_before_any_unlink(): void
    {
        $f = $this->pending();
        $ticket = $this->received($f);
        $command = $this->command($f);
        $before = DB::table('storage_accounts')->where('scope', 'global')->sole();
        $inject = true;
        DB::listen(function ($query) use (&$inject) {
            if ($inject && str_starts_with($query->sql, 'insert into `audit_events`') && in_array('resume.publication_pdf_reconciled', $query->bindings, true)) {
                $inject = false;
                throw new \RuntimeException('Synthetic producer-fence audit failure.');
            }
        });
        try {
            app(StorageReservations::class)->reconcilePublicationPdf($f['owner'], $this->contextFor($f['owner']), $f['resume'], $f['publication'], $f['receipt']['id'], $command);
            $this->fail('A failed audit must abort the complete fencing transaction.');
        } catch (\RuntimeException $error) {
            $this->assertSame('Synthetic producer-fence audit failure.', $error->getMessage());
        }
        $this->assertSame(PdfFixture::body(), Storage::disk('local')->get('reservations/'.$ticket['id'].'/payload'));
        $this->assertDatabaseHas('storage_reservations', ['id' => Uuid::fromString($ticket['id'])->getBytes(), 'state' => 'finalized', 'cleanup_requested' => false]);
        $this->assertDatabaseHas('generated_publication_pdfs', ['owner_id' => $f['owner']->id, 'state' => 'processing']);
        $this->assertSame(0, DB::table('publication_pdf_reconciliations')->where('owner_id', $f['owner']->id)->count());
        $this->assertSame((int) $before->used_bytes, (int) DB::table('storage_accounts')->where('scope', 'global')->value('used_bytes'));
        $this->postJson($f['route'], $command)->assertOk()->assertJsonPath('outcome', 'released');
    }

    public function test_older_orphan_attempt_remains_discoverable_after_twenty_later_failed_attempts(): void
    {
        $f = $this->pending();
        $ticket = $this->received($f);
        $this->postJson('/media/pdfs', ['reservationId' => $ticket['id'], 'expectedVersion' => $ticket['version'], 'name' => 'old-private-orphan.pdf', 'locale' => 'en'])->assertCreated();
        $storage = app(StorageReservations::class);
        $context = $this->contextFor($f['owner']);
        $storage->finishPublicationPdf($f['owner'], null, $f['receipt'], null);
        for ($number = 0; $number < 20; $number++) {
            $receipt = $storage->beginPublicationPdf($f['owner'], $context, $f['resume'], $f['publication'], (string) Uuid::uuid7());
            $storage->finishPublicationPdf($f['owner'], null, $receipt, null);
        }
        $next = $this->getJson($f['path'])->assertOk()->assertJsonCount(20, 'publication.pdfAttempts')->json('publication.pdfAttemptNext');
        $this->assertNotNull($next);
        $this->getJson($next)->assertOk()->assertJsonCount(1, 'publication.pdfAttempts')->assertJsonPath('publication.pdfAttempts.0.id', $f['receipt']['id']);
        $this->get($f['route'])->assertOk()->assertInertia(fn (AssertableInertia $page) => $page->component('PublicationPdfReconciliation')->where('reconciliation.outcome', 'eligible_orphan'));
    }
}
