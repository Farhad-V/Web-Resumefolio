<?php

namespace Tests\Feature;

use App\Models\Artifact;
use App\Models\Profile;
use App\Models\Resume;
use App\Models\User;
use App\Services\PdfValidator;
use App\Services\StorageCapacity;
use App\Services\StorageReservations;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunInSeparateProcess;
use Ramsey\Uuid\Uuid;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\Concerns\AuthenticatesAccounts;
use Tests\Support\PdfFixture;
use Tests\TestCase;

class PrivatePdfArtifactTest extends TestCase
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

    private function upload(string $body): array
    {
        $ticket = $this->postJson('/account/storage-reservations', ['operationId' => (string) Uuid::uuid7(), 'category' => 'pdf', 'bytes' => strlen($body)])->assertOk()->json('reservation');

        return $this->call('PUT', '/account/storage-reservations/'.$ticket['id'].'/content', [], [], [], ['CONTENT_TYPE' => 'application/octet-stream', 'HTTP_ACCEPT' => 'application/json', 'CONTENT_LENGTH' => (string) strlen($body)], $body)->assertOk()->json('reservation');
    }

    private function input(array $ticket, string $name = 'private-document.pdf'): array
    {
        return ['reservationId' => $ticket['id'], 'expectedVersion' => $ticket['version'], 'name' => $name, 'locale' => 'en'];
    }

    public function test_valid_pdf_is_private_byte_identical_download_only_and_replayed_once(): void
    {
        $this->signedIn(User::factory()->create());
        $body = PdfFixture::body();
        $ticket = $this->upload($body);
        $result = $this->postJson('/media/pdfs', $this->input($ticket))->assertCreated()->assertJsonPath('artifact.detectedMime', 'application/pdf')->assertJsonPath('artifact.state', 'usable');
        $id = $result->json('artifact.id');
        $this->get('/media/'.$id.'/content')->assertOk()->assertContent($body)->assertHeader('Content-Type', 'application/pdf')->assertHeader('Content-Disposition', 'attachment; filename=private-document.pdf')->assertHeader('Cache-Control', 'no-store, private');
        $this->get('/media/'.$id.'/content', ['Range' => 'bytes=0-7'])->assertStatus(206)->assertContent(substr($body, 0, 8));
        $this->head('/media/'.$id.'/content')->assertOk()->assertContent('');
        $this->postJson('/media/pdfs', $this->input($ticket))->assertOk()->assertJsonPath('artifact.id', $id);
        $this->postJson('/media/pdfs', $this->input($ticket, 'renamed.pdf'))->assertConflict();
        $this->assertDatabaseCount('artifacts', 1);
        $this->assertDatabaseCount('pdf_admissions', 1);
        $this->assertDatabaseCount('storage_reservations', 1);
        $this->assertDatabaseHas('storage_accounts', ['scope' => 'global', 'used_bytes' => strlen($body), 'reserved_bytes' => 0]);
        $this->assertSame(hash('sha256', $body, true), Artifact::query()->sole()->sha256);
        $this->get('/storage/'.$id)->assertNotFound();
    }

    public function test_fake_truncated_mismatched_and_active_pdfs_cannot_become_usable(): void
    {
        $this->signedIn(User::factory()->create());
        foreach (["%PDF-1.7\nnot a PDF\n%%EOF\n", substr(PdfFixture::body(), 0, -25), PdfFixture::body().'<script>fixture</script>',
            PdfFixture::body('/Open#41ction 6 0 R', ['<< /S /Java#53cript /JS (app.alert\(1\)) >>']),
            PdfFixture::body('/Names << /EmbeddedFiles << /Names [(payload) 6 0 R] >> >>', ['<< /Type /Filespec /F (payload.txt) >>'])] as $body) {
            $ticket = $this->upload($body);
            $this->postJson('/media/pdfs', $this->input($ticket))->assertUnprocessable();
        }
        $ticket = $this->upload(PdfFixture::body());
        $this->postJson('/media/pdfs', $this->input($ticket, 'wrong.txt'))->assertUnprocessable();
        $this->assertDatabaseMissing('artifacts', ['state' => 'usable']);
    }

    public function test_foreign_administrator_stale_incomplete_and_revoked_requests_are_denied(): void
    {
        $owner = User::factory()->create();
        $this->signedIn($owner);
        $ticket = $this->upload(PdfFixture::body());
        foreach ([User::factory()->create(), User::factory()->administrator()->create()] as $other) {
            $this->signedIn($other, $other->is_admin)->postJson('/media/pdfs', $this->input($ticket))->assertNotFound();
        }
        $this->signedIn($owner)->postJson('/media/pdfs', [...$this->input($ticket), 'expectedVersion' => 1])->assertConflict();
        $incomplete = $this->postJson('/account/storage-reservations', ['operationId' => (string) Uuid::uuid7(), 'category' => 'pdf', 'bytes' => 100])->assertOk()->json('reservation');
        $this->postJson('/media/pdfs', $this->input($incomplete))->assertConflict();
        DB::table('users')->where('id', $owner->id)->update(['session_generation' => 2]);
        $this->postJson('/media/pdfs', $this->input($ticket))->assertRedirect('/login');
        $this->assertDatabaseCount('artifacts', 0);
    }

    public function test_failed_pdf_stays_charged_until_explicit_retirement_and_cannot_restart(): void
    {
        $this->signedIn(User::factory()->create());
        $body = PdfFixture::body('/OpenAction 6 0 R', ['<< /S /Launch /F (fixture.exe) >>']);
        $ticket = $this->upload($body);
        $this->postJson('/media/pdfs', $this->input($ticket))->assertUnprocessable();
        $artifact = Artifact::query()->sole();
        $this->assertSame('failed', $artifact->state);
        $this->postJson('/media/pdfs', $this->input($ticket))->assertConflict();
        $this->assertDatabaseHas('storage_accounts', ['scope' => 'global', 'used_bytes' => strlen($body)]);
        $this->postJson('/media/'.Uuid::fromBytes($artifact->id).'/retirement', ['expectedVersion' => 2])->assertOk()->assertJsonPath('outcome', 'deleted');
        $this->assertDatabaseHas('storage_accounts', ['scope' => 'global', 'used_bytes' => 0, 'reserved_bytes' => 0]);
        $this->assertDatabaseCount('storage_reservations', 1);
    }

    // Build the large request fixture in a fresh 128M process, not the retained suite heap.
    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    public function test_selected_pdf_limit_rejects_one_byte_over_fifteen_mib(): void
    {
        $this->signedIn(User::factory()->create());
        $this->postJson('/account/storage-reservations', ['operationId' => (string) Uuid::uuid7(), 'category' => 'pdf', 'bytes' => 15728641])->assertUnprocessable();
        $this->assertDatabaseCount('storage_reservations', 0);
        $body = PdfFixture::exactSize(15728640);
        $this->assertSame(15728640, strlen($body));
        $ticket = $this->upload($body);
        $this->postJson('/media/pdfs', $this->input($ticket))->assertCreated()->assertJsonPath('artifact.sizeBytes', 15728640);
    }

    public function test_compressed_object_streams_are_inspected_and_empty_password_encryption_is_rejected(): void
    {
        $this->signedIn(User::factory()->create());
        $valid = PdfFixture::transform(PdfFixture::body(), ['--object-streams=generate']);
        $ticket = $this->upload($valid);
        $this->postJson('/media/pdfs', $this->input($ticket))->assertCreated();
        $active = PdfFixture::transform(PdfFixture::body('/Open#41ction 6 0 R', ['<< /S /Java#53cript /JS (app.alert\(1\)) >>']), ['--object-streams=generate']);
        $ticket = $this->upload($active);
        $this->postJson('/media/pdfs', $this->input($ticket))->assertUnprocessable();
        $encrypted = PdfFixture::transform(PdfFixture::body(), ['--encrypt', '', 'fixture-owner', '256', '--']);
        $ticket = $this->upload($encrypted);
        $this->postJson('/media/pdfs', $this->input($ticket))->assertUnprocessable();
        $this->assertSame(1, Artifact::query()->where('state', 'usable')->count());
    }

    public function test_pdf_selection_protects_it_and_removal_reclaims_only_after_unselecting(): void
    {
        $owner = User::factory()->create();
        $this->signedIn($owner);
        $ticket = $this->upload(PdfFixture::body());
        $id = $this->postJson('/media/pdfs', $this->input($ticket))->assertCreated()->json('artifact.id');
        $profile = Profile::query()->where('owner_id', $owner->id)->sole();
        $this->post('/resumes', ['title' => 'Private PDF evidence', 'locale' => 'en', 'expectedSourceVersion' => $profile->version, 'selectedEntryIds' => []])->assertRedirect();
        $resume = (string) Uuid::fromBytes(Resume::query()->where('owner_id', $owner->id)->sole()->id);
        $path = '/resumes/'.$resume.'/drafts/en';
        $this->patch($path, ['expectedVersion' => 1, 'entries' => [], 'selectedArtifactIds' => [$id]])->assertRedirect();
        $this->get($path.'/media/'.$id.'/content')->assertOk()->assertHeader('Content-Disposition', 'attachment; filename=private-document.pdf');
        $this->postJson('/media/'.$id.'/retirement', ['expectedVersion' => 2])->assertConflict();
        $this->patch($path, ['expectedVersion' => 2, 'entries' => [], 'selectedArtifactIds' => []])->assertRedirect();
        $this->postJson('/media/'.$id.'/retirement', ['expectedVersion' => 2])->assertOk()->assertJsonPath('outcome', 'deleted');
        $this->getJson('/media/'.$id.'/content')->assertNotFound();
        $this->assertDatabaseHas('storage_accounts', ['scope' => 'global', 'used_bytes' => 0, 'reserved_bytes' => 0]);
    }

    public function test_pdf_processor_excludes_live_retirement_and_stale_receipt_cannot_restore_an_abandoned_candidate(): void
    {
        $owner = User::factory()->create();
        $this->signedIn($owner);
        $ticket = $this->upload(PdfFixture::body());
        $slot = app(StorageCapacity::class)->acquirePdfProcessor();
        try {
            $this->postJson('/media/pdfs', $this->input($ticket))->assertStatus(429);
            $receipt = app(StorageReservations::class)->beginPdf($owner, $this->contextFor($owner), $ticket['id'], $ticket['version'], 'private-document.pdf', 'en');
            $this->postJson('/media/'.$receipt['artifactId'].'/retirement', ['expectedVersion' => 1])->assertStatus(429);
        } finally {
            fclose($slot);
        }
        $this->postJson('/media/'.$receipt['artifactId'].'/retirement', ['expectedVersion' => 1])->assertOk()->assertJsonPath('outcome', 'deleted');
        try {
            app(StorageReservations::class)->finishPdf($owner, $this->contextFor($owner), $receipt, true);
            $this->fail('A stale PDF receipt must not restore a retired candidate.');
        } catch (HttpException $exception) {
            $this->assertSame(409, $exception->getStatusCode());
        }
        $this->assertDatabaseHas('pdf_admissions', ['state' => 'failed', 'worker_token_hash' => null]);
    }

    public function test_revocation_after_parsing_and_missing_parser_fail_closed_without_extra_allocation(): void
    {
        $owner = User::factory()->create();
        $this->signedIn($owner);
        $ticket = $this->upload(PdfFixture::body());
        $validator = app(PdfValidator::class);
        app()->instance(PdfValidator::class, new class($validator, $owner) extends PdfValidator
        {
            public function __construct(private PdfValidator $real, private User $owner) {}

            public function validate($input): void
            {
                $this->real->validate($input);
                DB::table('users')->where('id', $this->owner->id)->update(['session_generation' => 2]);
            }
        });
        $this->postJson('/media/pdfs', $this->input($ticket))->assertForbidden();
        $this->assertDatabaseMissing('artifacts', ['state' => 'usable']);
        $this->assertDatabaseHas('pdf_admissions', ['state' => 'failed']);
        $this->assertDatabaseCount('storage_reservations', 1);
        app()->instance(PdfValidator::class, $validator);
        $this->signedIn($owner->fresh());
        config(['pdf_admission.qpdf_binary' => '/missing/qpdf']);
        $ticket = $this->upload(PdfFixture::body());
        $this->postJson('/media/pdfs', $this->input($ticket))->assertStatus(503);
        $this->assertDatabaseMissing('artifacts', ['state' => 'usable']);
        $this->assertDatabaseCount('storage_reservations', 2);
    }

    public function test_flooding_parser_output_is_bounded_and_the_worker_is_stopped(): void
    {
        $this->signedIn(User::factory()->create());
        $ticket = $this->upload(PdfFixture::body());
        $binary = Storage::disk('local')->path('synthetic-qpdf');
        file_put_contents($binary, <<<'PHP'
#!/usr/local/bin/php
<?php
for ($index = 0; $index < 32; $index++) {
    fwrite(STDOUT, str_repeat('x', 65536));
}
sleep(20);
PHP);
        chmod($binary, 0700);
        config(['pdf_admission.qpdf_binary' => $binary]);
        $start = microtime(true);
        $this->postJson('/media/pdfs', $this->input($ticket))->assertUnprocessable();
        $this->assertLessThan(9, microtime(true) - $start, 'The oversized-output worker must be stopped rather than waiting for its sleep.');
        $this->assertDatabaseHas('pdf_admissions', ['state' => 'failed']);
        $this->assertDatabaseMissing('artifacts', ['state' => 'usable']);
        $slot = app(StorageCapacity::class)->acquirePdfProcessor();
        fclose($slot);
    }
}
