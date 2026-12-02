<?php

namespace Tests\Feature;

use App\Models\Artifact;
use App\Models\Profile;
use App\Models\Resume;
use App\Models\StorageReservation;
use App\Models\User;
use App\Services\StorageCapacity;
use App\Services\StorageReservations;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Ramsey\Uuid\Uuid;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\Concerns\AuthenticatesAccounts;
use Tests\TestCase;

class ArtifactRetirementTest extends TestCase
{
    use AuthenticatesAccounts, DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        app()->instance(StorageCapacity::class, new class extends StorageCapacity
        {
            public bool $denyCleanup = false;

            public function snapshot(): array
            {
                return ['free' => 80 * 1024 ** 3, 'total' => 100 * 1024 ** 3];
            }

            public function removeTemporary(string $key): bool
            {
                return ! $this->denyCleanup && parent::removeTemporary($key);
            }
        });
    }

    private function upload(string $category = 'text'): array
    {
        $body = 'Retirement fixture text';
        if ($category === 'image') {
            $image = imagecreatetruecolor(8, 5);
            ob_start();
            imagepng($image);
            $body = ob_get_clean();
            imagedestroy($image);
        }
        $ticket = $this->postJson('/account/storage-reservations', ['operationId' => (string) Uuid::uuid7(), 'category' => $category, 'bytes' => strlen($body)])->assertOk()->json('reservation');

        return $this->call('PUT', '/account/storage-reservations/'.$ticket['id'].'/content', [], [], [], ['CONTENT_TYPE' => 'application/octet-stream', 'HTTP_ACCEPT' => 'application/json', 'CONTENT_LENGTH' => (string) strlen($body)], $body)->assertOk()->json('reservation');
    }

    private function file(string $category = 'text'): Artifact
    {
        $ticket = $this->upload($category);
        $this->postJson($category === 'image' ? '/media/images' : '/media/text', ['reservationId' => $ticket['id'], 'expectedVersion' => $ticket['version'],
            'name' => $category === 'image' ? 'fixture.png' : 'fixture.txt', 'locale' => null])->assertCreated();

        return Artifact::query()->orderByDesc('id')->firstOrFail();
    }

    private function path(Artifact $artifact): string
    {
        return '/media/'.Uuid::fromBytes($artifact->id).'/retirement';
    }

    public function test_preview_does_not_change_bytes_and_unreferenced_text_retires_exactly_once(): void
    {
        $owner = User::factory()->create();
        $this->signedIn($owner);
        $artifact = $this->file();
        $version = (int) $artifact->version;
        $this->getJson($this->path($artifact))->assertOk()->assertJsonPath('outcome', 'eligible')->assertJsonPath('copies', 1);
        $this->assertSame('usable', $artifact->fresh()->state);
        Storage::disk('local')->assertExists($artifact->storage_key);
        $this->assertDatabaseCount('artifact_retirements', 0);
        foreach ([1, 2] as $attempt) {
            $this->postJson($this->path($artifact), ['expectedVersion' => $version])->assertOk()->assertJsonPath('outcome', 'deleted');
        }
        Storage::disk('local')->assertMissing($artifact->storage_key);
        $this->assertDatabaseHas('storage_accounts', ['scope' => 'global', 'used_bytes' => 0, 'reserved_bytes' => 0]);
        $this->assertSame(1, DB::table('audit_events')->where('event_type', 'storage.artifact_retired')->count());
        $this->getJson('/media/'.Uuid::fromBytes($artifact->id).'/content')->assertNotFound();
    }

    public function test_draft_selection_blocks_retirement_even_without_a_projection_reference(): void
    {
        $owner = User::factory()->create();
        $this->signedIn($owner);
        $artifact = $this->file();
        $profile = Profile::query()->where('owner_id', $owner->id)->sole();
        $this->post('/resumes', ['title' => 'Retained selection', 'locale' => 'en', 'expectedSourceVersion' => $profile->version, 'selectedEntryIds' => []])->assertRedirect();
        $resume = (string) Uuid::fromBytes(Resume::query()->sole()->id);
        $this->patch('/resumes/'.$resume.'/drafts/en', ['expectedVersion' => 1, 'entries' => [], 'selectedArtifactIds' => [(string) Uuid::fromBytes($artifact->id)]])->assertRedirect();
        DB::table('storage_references')->where('consumer_type', 'draft')->delete();
        $this->getJson($this->path($artifact))->assertOk()->assertJsonPath('outcome', 'held_reference');
        $this->postJson($this->path($artifact), ['expectedVersion' => 1])->assertConflict();
        $this->assertSame('usable', $artifact->fresh()->state);
        $this->patch('/resumes/'.$resume.'/drafts/en', ['expectedVersion' => 2, 'entries' => [], 'selectedArtifactIds' => []])->assertRedirect();
        $this->postJson($this->path($artifact), ['expectedVersion' => 1])->assertOk()->assertJsonPath('outcome', 'deleted');
        $this->patchJson('/resumes/'.$resume.'/drafts/en', ['expectedVersion' => 3, 'entries' => [], 'selectedArtifactIds' => [(string) Uuid::fromBytes($artifact->id)]])->assertUnprocessable();
    }

    public function test_publication_submission_rendition_and_legacy_protection_hold_both_image_copies(): void
    {
        $owner = User::factory()->create();
        $this->signedIn($owner);
        $artifact = $this->file('image');
        foreach (['publication', 'submission', 'rendition'] as $kind) {
            $consumer = Uuid::uuid7()->getBytes();
            DB::table('storage_references')->insert(['reservation_id' => $artifact->reservation_id, 'owner_id' => $owner->id, 'consumer_type' => $kind, 'consumer_id' => $consumer, 'created_at' => now()]);
            $this->postJson($this->path($artifact), ['expectedVersion' => 2])->assertConflict();
            DB::table('storage_references')->where('consumer_id', $consumer)->delete();
        }
        DB::table('storage_reservations')->where('id', $artifact->reservation_id)->update(['legacy_protected' => true]);
        $this->getJson($this->path($artifact))->assertOk()->assertJsonPath('outcome', 'held_reference');
        $this->assertSame('usable', $artifact->fresh()->state);
        $this->assertSame(2, DB::table('storage_references')->where('consumer_type', 'artifact')->count());
    }

    public function test_complete_image_retirement_removes_only_its_source_and_output_and_settles_both(): void
    {
        $this->signedIn(User::factory()->create());
        $retained = $this->file();
        $image = $this->file('image');
        $this->getJson($this->path($image))->assertOk()->assertJsonPath('copies', 2);
        $this->postJson($this->path($image), ['expectedVersion' => 2])->assertOk()->assertJsonPath('outcome', 'deleted');
        $this->assertSame('usable', $retained->fresh()->state);
        $this->assertSame('Retirement fixture text', Storage::disk('local')->get($retained->storage_key));
        $this->assertDatabaseHas('storage_accounts', ['scope' => 'global', 'used_bytes' => $retained->size_bytes, 'reserved_bytes' => 0]);
        $this->assertSame(2, DB::table('storage_reservations')->where('state', 'released')->count());
    }

    public function test_live_processor_excludes_reconciliation_and_abandoned_image_receipt_is_fenced(): void
    {
        $owner = User::factory()->create();
        $this->signedIn($owner);
        $ticket = $this->upload('image');
        $receipt = app(StorageReservations::class)->beginImage($owner, $this->contextFor($owner), $ticket['id'], $ticket['version'], 'abandoned.png', null);
        $artifact = Artifact::query()->sole();
        $slot = app(StorageCapacity::class)->acquireImageProcessor();
        try {
            $this->postJson($this->path($artifact), ['expectedVersion' => 1])->assertStatus(429);
        } finally {
            fclose($slot);
        }
        $this->postJson($this->path($artifact), ['expectedVersion' => 1])->assertOk()->assertJsonPath('outcome', 'deleted');
        $this->assertDatabaseHas('image_admissions', ['state' => 'failed', 'worker_token_hash' => null]);
        try {
            app(StorageReservations::class)->completeImage($owner, $this->contextFor($owner), $receipt, StorageReservation::query()->whereKey(Uuid::fromString($receipt['outputId'])->getBytes())->sole(), []);
            $this->fail('A stale image worker receipt cannot restore retired content.');
        } catch (HttpException $exception) {
            $this->assertSame(409, $exception->getStatusCode());
        }
        app(StorageReservations::class)->failImage($owner, $receipt);
        $this->assertSame('deleted', $artifact->fresh()->state);
        $this->postJson('/media/images', ['reservationId' => $ticket['id'], 'expectedVersion' => $ticket['version'], 'name' => 'abandoned.png', 'locale' => null])->assertConflict();
        $this->assertDatabaseHas('storage_accounts', ['scope' => 'global', 'used_bytes' => 0, 'reserved_bytes' => 0]);
        $this->assertNotEmpty($receipt['token']);
    }

    public function test_failed_cleanup_stays_charged_and_retry_uses_the_same_retirement_intent(): void
    {
        $this->signedIn(User::factory()->create());
        $artifact = $this->file();
        $capacity = app(StorageCapacity::class);
        $capacity->denyCleanup = true;
        $this->postJson($this->path($artifact), ['expectedVersion' => 1])->assertOk()->assertJsonPath('outcome', 'cleanup_pending');
        $this->assertSame('deleting', $artifact->fresh()->state);
        $this->assertDatabaseHas('storage_accounts', ['scope' => 'global', 'used_bytes' => $artifact->size_bytes]);
        $this->getJson('/media/'.Uuid::fromBytes($artifact->id).'/content')->assertNotFound();
        $capacity->denyCleanup = false;
        $this->postJson($this->path($artifact), ['expectedVersion' => 1])->assertOk()->assertJsonPath('outcome', 'deleted');
        $this->assertDatabaseCount('artifact_retirements', 1);
        $this->assertDatabaseHas('storage_accounts', ['scope' => 'global', 'used_bytes' => 0, 'reserved_bytes' => 0]);
    }

    public function test_foreign_administrator_stale_and_revoked_requests_cannot_retire(): void
    {
        $owner = User::factory()->create();
        $this->signedIn($owner);
        $artifact = $this->file();
        foreach ([User::factory()->create(), User::factory()->administrator()->create()] as $other) {
            $this->signedIn($other, $other->is_admin)->getJson($this->path($artifact))->assertNotFound();
            $this->postJson($this->path($artifact), ['expectedVersion' => 1])->assertNotFound();
        }
        $this->signedIn($owner)->postJson($this->path($artifact), ['expectedVersion' => 9])->assertConflict();
        DB::table('users')->where('id', $owner->id)->update(['session_generation' => 2]);
        $this->postJson($this->path($artifact), ['expectedVersion' => 1])->assertRedirect('/login');
        Storage::disk('local')->assertExists($artifact->storage_key);
        $this->assertDatabaseCount('artifact_retirements', 0);
    }

    public function test_active_receiver_excludes_cleanup_and_unproven_replacement_bytes_remain_held(): void
    {
        $this->signedIn(User::factory()->create());
        $artifact = $this->file();
        $slot = app(StorageCapacity::class)->acquireReceiver();
        try {
            $this->postJson($this->path($artifact), ['expectedVersion' => 1])->assertStatus(429);
            $this->assertDatabaseCount('artifact_retirements', 0);
        } finally {
            fclose($slot);
        }
        $path = Storage::disk('local')->path($artifact->storage_key);
        file_put_contents($path.'.replacement', 'Unproven unrelated bytes');
        rename($path.'.replacement', $path);
        foreach ([1, 2] as $attempt) {
            $this->postJson($this->path($artifact), ['expectedVersion' => 1])->assertOk()->assertJsonPath('outcome', 'cleanup_pending');
        }
        $this->assertSame('Unproven unrelated bytes', Storage::disk('local')->get($artifact->storage_key));
        $this->assertDatabaseHas('storage_accounts', ['scope' => 'global', 'used_bytes' => $artifact->size_bytes]);
        $this->assertSame('deleting', $artifact->fresh()->state);
    }
}
