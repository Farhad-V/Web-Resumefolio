<?php

namespace Tests\Feature;

use App\Models\Artifact;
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

class ArtifactDeviceRebindTest extends TestCase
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

    private function fixture(bool $image = false): array
    {
        $owner = User::factory()->create();
        $this->signedIn($owner);
        $body = 'Retained synthetic canonical bytes';
        if ($image) {
            $bitmap = imagecreatetruecolor(8, 8);
            ob_start();
            imagepng($bitmap);
            $body = ob_get_clean();
            imagedestroy($bitmap);
        }
        $ticket = $this->postJson('/account/storage-reservations', ['operationId' => (string) Uuid::uuid7(), 'category' => $image ? 'image' : 'text', 'bytes' => strlen($body)])->assertOk()->json('reservation');
        $ticket = $this->call('PUT', '/account/storage-reservations/'.$ticket['id'].'/content', [], [], [], ['CONTENT_TYPE' => 'application/octet-stream', 'HTTP_ACCEPT' => 'application/json', 'CONTENT_LENGTH' => (string) strlen($body)], $body)->assertOk()->json('reservation');
        $id = $this->postJson($image ? '/media/images' : '/media/text', ['reservationId' => $ticket['id'], 'expectedVersion' => $ticket['version'], 'name' => $image ? 'retained.png' : 'retained.txt', 'locale' => null])->assertCreated()->json('artifact.id');
        $artifact = Artifact::findOrFail(Uuid::fromString($id)->getBytes());
        $to = stat(Storage::disk('local')->path($artifact->storage_key))['dev'];
        $from = $to + 16;
        // Deterministic device-renumbering fixture: inode/bytes remain unchanged.
        foreach (StorageReservation::query()->where('owner_id', $owner->id)->get() as $row) {
            $stat = stat(Storage::disk('local')->path($row->temporaryKey()));
            $row->payload_identity = hash('sha256', $from.':'.$stat['ino'], true);
            $row->save();
        }

        return [$owner, $id, $artifact, $from, $to];
    }

    private function command(User $owner, string $id, int $from, int $to, bool $apply = false, int $version = 1): array
    {
        return ['owner' => $owner->getAuthIdentifier(), 'artifact' => $id, '--from-device' => (string) $from, '--to-device' => (string) $to,
            '--environment' => 'testing', '--database' => 'resumefolio_core_test', '--review' => 'GH-99', '--apply' => $apply, '--expected-version' => (string) $version];
    }

    public function test_explicit_preview_and_apply_restore_device_renumbering_without_changing_content_references_or_quota(): void
    {
        [$owner, $id, $artifact, $from, $to] = $this->fixture();
        $before = serialize(DB::table('storage_accounts')->orderBy('scope')->orderBy('subject_key')->get()->all());
        $references = serialize(DB::table('storage_references')->orderBy('reservation_id')->get()->all());
        $identity = StorageReservation::findOrFail($artifact->reservation_id)->payload_identity;
        $audits = DB::table('audit_events')->count();
        $this->get('/media/'.$id.'/content')->assertConflict();
        $this->artisan('storage:rebind-device', $this->command($owner, $id, $from, $to))->assertSuccessful();
        $this->assertSame($identity, StorageReservation::findOrFail($artifact->reservation_id)->payload_identity);
        $this->assertDatabaseCount('audit_events', $audits);
        $this->artisan('storage:rebind-device', $this->command($owner, $id, $from, $to, true))->assertSuccessful();
        $this->get('/media/'.$id.'/content')->assertOk()->assertContent('Retained synthetic canonical bytes');
        $this->get('/media/'.$id.'/content', ['Range' => 'bytes=0-7'])->assertStatus(206)->assertContent('Retained');
        $this->assertSame($before, serialize(DB::table('storage_accounts')->orderBy('scope')->orderBy('subject_key')->get()->all()));
        $this->assertSame($references, serialize(DB::table('storage_references')->orderBy('reservation_id')->get()->all()));
        $this->assertSame(2, (int) $artifact->fresh()->version);
        $this->assertDatabaseHas('audit_events', ['event_type' => 'storage.device_rebound', 'actor_id' => null, 'resource_id' => $artifact->id]);
        $this->signedIn(User::factory()->create())->get('/media/'.$id.'/content')->assertNotFound();
        $this->signedIn($owner);
        DB::table('users')->where('id', $owner->id)->update(['session_generation' => 2]);
        $this->get('/media/'.$id.'/content')->assertRedirect('/login');
    }

    public function test_image_source_and_canonical_copy_rebind_atomically_and_can_retire(): void
    {
        [$owner, $id, $artifact, $from, $to] = $this->fixture(true);
        $this->assertSame(2, StorageReservation::query()->where('owner_id', $owner->id)->count());
        $this->artisan('storage:rebind-device', $this->command($owner, $id, $from, $to, true, 2))->assertSuccessful();
        $this->get('/media/'.$id.'/content')->assertOk();
        $this->postJson('/media/'.$id.'/retirement', ['expectedVersion' => 3])->assertOk()->assertJsonPath('outcome', 'deleted');
        $this->assertDatabaseHas('storage_accounts', ['scope' => 'global', 'used_bytes' => 0]);
    }

    public function test_equal_digest_at_a_replaced_inode_is_not_authority_to_rebind(): void
    {
        [$owner, $id, $artifact, $from, $to] = $this->fixture();
        $disk = Storage::disk('local');
        $path = $disk->path($artifact->storage_key);
        rename($path, $path.'.original');
        file_put_contents($path, 'Retained synthetic canonical bytes');
        $this->denied($owner, $id, $from, $to);
    }

    public function test_invalid_image_source_rolls_back_both_copies(): void
    {
        [$owner, $id, $artifact, $from, $to] = $this->fixture(true);
        $source = StorageReservation::query()->where('owner_id', $owner->id)->where('id', '!=', $artifact->reservation_id)->sole();
        $path = Storage::disk('local')->path($source->temporaryKey());
        file_put_contents($path, str_repeat('x', $source->materialized_bytes));
        $this->denied($owner, $id, $from, $to, 2);
        $this->get('/media/'.$id.'/content')->assertConflict();
    }

    public function test_path_replacement_during_review_is_denied_and_locks_are_released(): void
    {
        [$owner, $id, $artifact, $from, $to] = $this->fixture();
        app()->instance(StorageCapacity::class, new class extends StorageCapacity
        {
            private int $inspections = 0;

            public function inspectTemporary(string $key): array
            {
                if (++$this->inspections === 3) {
                    $path = Storage::disk('local')->path($key);
                    rename($path, $path.'.original');
                    copy($path.'.original', $path);
                }

                return parent::inspectTemporary($key);
            }
        });
        app()->forgetInstance(StorageReservations::class);
        $this->denied($owner, $id, $from, $to);
        $slot = app(StorageCapacity::class)->acquireImageProcessor();
        fclose($slot);
        $barrier = app(StorageCapacity::class)->acquireReconciliationBarrier();
        foreach ($barrier as $file) {
            fclose($file);
        }
        $this->addToAssertionCount(1);
    }

    public function test_same_inode_changed_digest_wrong_device_stale_version_and_symlink_are_denied(): void
    {
        [$owner, $id, $artifact, $from, $to] = $this->fixture();
        $this->denied($owner, $id, $from + 1, $to);
        $this->denied($owner, $id, $from, $to + 1);
        $this->denied($owner, $id, $from, $to, 9);
        $path = Storage::disk('local')->path($artifact->storage_key);
        file_put_contents($path, str_repeat('x', strlen('Retained synthetic canonical bytes')));
        $this->denied($owner, $id, $from, $to);
        rename($path, $path.'.original');
        symlink($path.'.original', $path);
        $this->denied($owner, $id, $from, $to);
    }

    private function denied(User $owner, string $id, int $from, int $to, int $version = 1): void
    {
        $before = serialize(DB::table('storage_reservations')->orderBy('id')->get()->all());
        try {
            app(StorageReservations::class)->rebindArtifactDevice($owner, $id, $from, $to, $version, true, 'GH-99');
            $this->fail('Unproven device transition must be refused.');
        } catch (HttpException $exception) {
            $this->assertSame(409, $exception->getStatusCode());
        }
        $this->assertSame($before, serialize(DB::table('storage_reservations')->orderBy('id')->get()->all()));
        $this->assertDatabaseMissing('audit_events', ['event_type' => 'storage.device_rebound']);
    }

    public function test_operator_command_refuses_wrong_target_or_missing_review(): void
    {
        [$owner, $id, $artifact, $from, $to] = $this->fixture();
        $input = $this->command($owner, $id, $from, $to, true);
        $this->artisan('storage:rebind-device', array_replace($input, ['--database' => 'other']))->assertFailed();
        $this->artisan('storage:rebind-device', array_replace($input, ['--review' => '']))->assertFailed();
        $this->artisan('storage:rebind-device', array_replace($input, ['--from-device' => '-1']))->assertFailed();
        $this->get('/media/'.$id.'/content')->assertConflict();
    }
}
