<?php

namespace Tests\Feature;

use App\Models\Artifact;
use App\Models\Profile;
use App\Models\Resume;
use App\Models\User;
use App\Services\AvValidator;
use App\Services\StorageCapacity;
use App\Services\StorageReservations;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Ramsey\Uuid\Uuid;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\Concerns\AuthenticatesAccounts;
use Tests\Support\AvFixture;
use Tests\TestCase;

class PrivateAvArtifactTest extends TestCase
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

    private function upload(string $body, string $category = 'audio'): array
    {
        $ticket = $this->postJson('/account/storage-reservations', ['operationId' => (string) Uuid::uuid7(), 'category' => $category, 'bytes' => strlen($body)])->assertOk()->json('reservation');

        return $this->call('PUT', '/account/storage-reservations/'.$ticket['id'].'/content', [], [], [], ['CONTENT_TYPE' => 'application/octet-stream', 'HTTP_ACCEPT' => 'application/json', 'CONTENT_LENGTH' => (string) strlen($body)], $body)->assertOk()->json('reservation');
    }

    private function input(array $ticket, string $name = 'private-audio.mp3'): array
    {
        return ['reservationId' => $ticket['id'], 'expectedVersion' => $ticket['version'], 'name' => $name, 'locale' => 'en'];
    }

    public function test_valid_mp3_is_private_byte_identical_and_replayed_once(): void
    {
        $this->signedIn(User::factory()->create());
        $body = AvFixture::mp3();
        $ticket = $this->upload($body);
        $result = $this->postJson('/media/av', $this->input($ticket))->assertCreated()->assertJsonPath('artifact.detectedMime', 'audio/mpeg')->assertJsonPath('artifact.state', 'usable');
        $id = $result->json('artifact.id');
        $this->get('/media/'.$id.'/content')->assertOk()->assertStreamedContent($body)->assertHeader('Content-Type', 'audio/mpeg')->assertHeader('Content-Disposition', 'inline; filename=private-audio.mp3')->assertHeader('Cache-Control', 'no-store, private');
        $this->get('/media/'.$id.'/content', ['Range' => 'bytes=0-7'])->assertStatus(206)->assertStreamedContent(substr($body, 0, 8));
        $this->head('/media/'.$id.'/content')->assertOk()->assertContent('');
        $this->postJson('/media/av', $this->input($ticket))->assertOk()->assertJsonPath('artifact.id', $id);
        $this->postJson('/media/av', $this->input($ticket, 'renamed.mp3'))->assertConflict();
        $this->assertDatabaseCount('artifacts', 1);
        $this->assertDatabaseCount('av_admissions', 1);
        $this->assertDatabaseCount('storage_reservations', 1);
        $this->assertDatabaseHas('storage_accounts', ['scope' => 'global', 'used_bytes' => strlen($body), 'reserved_bytes' => 0]);
        $this->assertSame(hash('sha256', $body, true), Artifact::query()->sole()->sha256);
        $this->get('/storage/'.$id)->assertNotFound();
    }

    public function test_supported_video_containers_are_byte_identical_and_range_playable(): void
    {
        $this->signedIn(User::factory()->create());
        foreach (['mp4' => 'video/mp4', 'webm' => 'video/webm'] as $extension => $mime) {
            $body = AvFixture::encode($extension, withAudio: true);
            $ticket = $this->upload($body, 'video');
            $id = $this->postJson('/media/av', $this->input($ticket, 'clip.'.$extension))->assertCreated()->assertJsonPath('artifact.detectedMime', $mime)->json('artifact.id');
            $this->get('/media/'.$id.'/content')->assertOk()->assertHeader('Content-Type', $mime)->assertHeader('Content-Security-Policy', "default-src 'none'; media-src 'self'; sandbox allow-same-origin")->assertStreamedContent($body);
            $this->get('/media/'.$id.'/content', ['Range' => 'bytes=-12'])->assertStatus(206)->assertStreamedContent(substr($body, -12));
            $this->get('/media/'.$id.'/content', ['Range' => 'bytes=999999-'])->assertStatus(416);
            $this->get('/media/'.$id.'/content?download=1')->assertHeader('Content-Disposition', 'attachment; filename=clip.'.$extension);
        }
    }

    public function test_fake_mismatch_unsupported_codec_and_truncated_media_are_unusable(): void
    {
        $this->signedIn(User::factory()->create());
        $body = AvFixture::mp3();
        foreach ([['fake bytes', 'audio', 'clip.mp3'], [$body, 'video', 'clip.mp4'], [AvFixture::encode('mp4', true), 'video', 'clip.mp4'], [substr(AvFixture::encode('mp4'), 0, 100), 'video', 'clip.mp4']] as [$bytes, $category, $name]) {
            $this->postJson('/media/av', $this->input($this->upload($bytes, $category), $name))->assertUnprocessable();
        }
        $this->assertDatabaseMissing('artifacts', ['state' => 'usable']);
        $artifact = Artifact::query()->where('state', 'failed')->firstOrFail();
        $this->get('/media/'.Uuid::fromBytes($artifact->id).'/content')->assertNotFound();
        $this->postJson('/media/'.Uuid::fromBytes($artifact->id).'/retirement', ['expectedVersion' => 2])->assertOk()->assertJsonPath('outcome', 'deleted');
    }

    public function test_current_policy_and_canonical_bytes_are_enforced(): void
    {
        $this->signedIn(User::factory()->create());
        $body = AvFixture::mp3();
        $ticket = $this->upload($body);
        $policy = json_decode(DB::table('storage_policies')->where('id', 1)->value('file_bytes_json'), true, flags: JSON_THROW_ON_ERROR);
        $policy['audio'] = strlen($body) - 1;
        DB::table('storage_policies')->where('id', 1)->update(['file_bytes_json' => json_encode($policy, JSON_THROW_ON_ERROR)]);
        $this->postJson('/media/av', $this->input($ticket))->assertUnprocessable();
        $policy['audio'] = 52428800;
        DB::table('storage_policies')->where('id', 1)->update(['file_bytes_json' => json_encode($policy, JSON_THROW_ON_ERROR)]);
        $id = $this->postJson('/media/av', $this->input($ticket))->assertCreated()->json('artifact.id');
        $artifact = Artifact::query()->sole();
        $path = Storage::disk('local')->path($artifact->storage_key);
        $file = fopen($path, 'r+b');
        fwrite($file, 'tampered');
        fclose($file);
        $this->get('/media/'.$id.'/content')->assertConflict();
        $this->postJson('/account/storage-reservations', ['operationId' => (string) Uuid::uuid7(), 'category' => 'audio', 'bytes' => 52428801])->assertUnprocessable();
        $this->postJson('/account/storage-reservations', ['operationId' => (string) Uuid::uuid7(), 'category' => 'video', 'bytes' => 262144001])->assertUnprocessable();
    }

    public function test_webm_requires_its_actual_doctype_and_invalid_ebml_lengths_are_rejected(): void
    {
        $this->signedIn(User::factory()->create());
        $body = AvFixture::encode('webm');
        $this->assertStringContainsString('webm', substr($body, 0, 100));
        foreach ([str_replace('webm', 'mkvx', $body), "\x1a\x45\xdf\xa3\xff\x42\x82\x84webm"] as $invalid) {
            $this->postJson('/media/av', $this->input($this->upload($invalid, 'video'), 'clip.webm'))->assertUnprocessable();
        }
        $this->assertDatabaseCount('artifacts', 0);
    }

    public function test_foreign_administrator_stale_and_revoked_requests_cannot_admit_or_read(): void
    {
        $owner = User::factory()->create();
        $this->signedIn($owner);
        $ticket = $this->upload(AvFixture::mp3());
        foreach ([User::factory()->create(), User::factory()->administrator()->create()] as $other) {
            $this->signedIn($other, $other->is_admin)->postJson('/media/av', $this->input($ticket))->assertNotFound();
        }
        $this->signedIn($owner)->postJson('/media/av', [...$this->input($ticket), 'expectedVersion' => 1])->assertConflict();
        $id = $this->postJson('/media/av', $this->input($ticket))->assertCreated()->json('artifact.id');
        $this->signedIn(User::factory()->create())->get('/media/'.$id.'/content')->assertNotFound();
        $this->signedIn($owner);
        DB::table('users')->where('id', $owner->id)->update(['session_generation' => 2]);
        $this->get('/media/'.$id.'/content')->assertRedirect('/login');
    }

    public function test_replay_does_not_restore_retired_or_failed_receipts_and_live_slot_blocks_retirement(): void
    {
        $owner = User::factory()->create();
        $this->signedIn($owner);
        $ticket = $this->upload(AvFixture::mp3());
        $id = $this->postJson('/media/av', $this->input($ticket))->assertCreated()->json('artifact.id');
        $slot = app(StorageCapacity::class)->acquireAvProcessor();
        try {
            $this->postJson('/media/'.$id.'/retirement', ['expectedVersion' => 2])->assertStatus(429);
        } finally {
            fclose($slot);
        }
        $this->postJson('/media/'.$id.'/retirement', ['expectedVersion' => 2])->assertOk()->assertJsonPath('outcome', 'deleted');
        $this->postJson('/media/av', $this->input($ticket))->assertConflict();
        $this->assertDatabaseHas('storage_accounts', ['scope' => 'global', 'used_bytes' => 0]);
    }

    public function test_av_selection_protects_it_and_removal_reclaims_only_after_unselecting(): void
    {
        $owner = User::factory()->create();
        $this->signedIn($owner);
        $ticket = $this->upload(AvFixture::mp3());
        $id = $this->postJson('/media/av', $this->input($ticket))->assertCreated()->json('artifact.id');
        $profile = Profile::query()->where('owner_id', $owner->id)->sole();
        $this->post('/resumes', ['title' => 'Private audio evidence', 'locale' => 'en', 'expectedSourceVersion' => $profile->version, 'selectedEntryIds' => []])->assertRedirect();
        $resume = (string) Uuid::fromBytes(Resume::query()->where('owner_id', $owner->id)->sole()->id);
        $path = '/resumes/'.$resume.'/drafts/en';
        $this->patch($path, ['expectedVersion' => 1, 'entries' => [], 'selectedArtifactIds' => [$id]])->assertRedirect();
        $this->get($path.'/media/'.$id.'/content')->assertOk()->assertHeader('Content-Disposition', 'inline; filename=private-audio.mp3');
        $this->postJson('/media/'.$id.'/retirement', ['expectedVersion' => 2])->assertConflict();
        $this->patch($path, ['expectedVersion' => 2, 'entries' => [], 'selectedArtifactIds' => []])->assertRedirect();
        $this->postJson('/media/'.$id.'/retirement', ['expectedVersion' => 2])->assertOk()->assertJsonPath('outcome', 'deleted');
        $this->getJson('/media/'.$id.'/content')->assertNotFound();
        $this->assertDatabaseHas('storage_accounts', ['scope' => 'global', 'used_bytes' => 0, 'reserved_bytes' => 0]);
    }

    public function test_av_processor_excludes_live_retirement_and_stale_receipt_cannot_restore_an_abandoned_candidate(): void
    {
        $owner = User::factory()->create();
        $this->signedIn($owner);
        $ticket = $this->upload(AvFixture::mp3());
        $slot = app(StorageCapacity::class)->acquireAvProcessor();
        try {
            $this->postJson('/media/av', $this->input($ticket))->assertStatus(429);
            $receipt = app(StorageReservations::class)->beginAv($owner, $this->contextFor($owner), $ticket['id'], $ticket['version'], 'private-audio.mp3', 'en');
            $this->postJson('/media/'.$receipt['artifactId'].'/retirement', ['expectedVersion' => 1])->assertStatus(429);
        } finally {
            fclose($slot);
        }
        $this->postJson('/media/'.$receipt['artifactId'].'/retirement', ['expectedVersion' => 1])->assertOk()->assertJsonPath('outcome', 'deleted');
        try {
            app(StorageReservations::class)->finishAv($owner, $this->contextFor($owner), $receipt, true);
            $this->fail('A stale media receipt must not restore a retired candidate.');
        } catch (HttpException $exception) {
            $this->assertSame(409, $exception->getStatusCode());
        }
        $this->assertDatabaseHas('av_admissions', ['state' => 'failed', 'worker_token_hash' => null]);
    }

    public function test_revocation_after_parsing_and_missing_parser_fail_closed_without_extra_allocation(): void
    {
        $owner = User::factory()->create();
        $this->signedIn($owner);
        $ticket = $this->upload(AvFixture::mp3());
        $validator = app(AvValidator::class);
        app()->instance(AvValidator::class, new class($validator, $owner) extends AvValidator
        {
            public function __construct(private AvValidator $real, private User $owner) {}

            public function validate($input, string $name): void
            {
                $this->real->validate($input, $name);
                DB::table('users')->where('id', $this->owner->id)->update(['session_generation' => 2]);
            }
        });
        $this->postJson('/media/av', $this->input($ticket))->assertForbidden();
        $this->assertDatabaseMissing('artifacts', ['state' => 'usable']);
        $this->assertDatabaseHas('av_admissions', ['state' => 'failed']);
        $this->assertDatabaseCount('storage_reservations', 1);
        app()->instance(AvValidator::class, $validator);
        $this->signedIn($owner->fresh());
        config(['av_admission.ffprobe_binary' => '/missing/ffprobe']);
        $ticket = $this->upload(AvFixture::mp3());
        $this->postJson('/media/av', $this->input($ticket))->assertStatus(503);
        $this->assertDatabaseMissing('artifacts', ['state' => 'usable']);
        $this->assertDatabaseCount('storage_reservations', 2);
    }

    public function test_flooding_parser_output_is_bounded_and_the_worker_is_stopped(): void
    {
        $this->signedIn(User::factory()->create());
        $ticket = $this->upload(AvFixture::mp3());
        $binary = Storage::disk('local')->path('synthetic-ffprobe');
        file_put_contents($binary, <<<'PHP'
#!/usr/local/bin/php
<?php
for ($index = 0; $index < 32; $index++) {
    fwrite(STDOUT, str_repeat('x', 65536));
}
sleep(20);
PHP);
        chmod($binary, 0700);
        config(['av_admission.ffprobe_binary' => $binary]);
        $start = microtime(true);
        $this->postJson('/media/av', $this->input($ticket))->assertUnprocessable();
        $this->assertLessThan(9, microtime(true) - $start, 'The oversized-output worker must be stopped rather than waiting for its sleep.');
        $this->assertDatabaseHas('av_admissions', ['state' => 'failed']);
        $this->assertDatabaseMissing('artifacts', ['state' => 'usable']);
        $slot = app(StorageCapacity::class)->acquireAvProcessor();
        fclose($slot);
    }
}
