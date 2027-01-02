<?php

namespace Tests\Feature;

use App\Models\Artifact;
use App\Models\StorageReservation;
use App\Models\User;
use App\Services\StorageCapacity;
use App\Services\StorageReservations;
use Illuminate\Encryption\Encrypter;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Ramsey\Uuid\Uuid;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\Concerns\AuthenticatesAccounts;
use Tests\TestCase;

class ArtifactCopyRecoveryTest extends TestCase
{
    use AuthenticatesAccounts, DatabaseTransactions;

    private string $target;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        $this->target = (string) Uuid::uuid7();
        app()->instance(StorageCapacity::class, new class extends StorageCapacity
        {
            public function snapshot(): array
            {
                return ['free' => 80 * 1024 ** 3, 'total' => 100 * 1024 ** 3];
            }
        });
    }

    protected function tearDown(): void
    {
        $this->artisan('up');
        parent::tearDown();
    }

    private function fixture(bool $image = false): array
    {
        $owner = User::factory()->create();
        $this->signedIn($owner);
        $body = 'Authenticated retained canonical content.';
        if ($image) {
            $bitmap = imagecreatetruecolor(8, 8);
            ob_start();
            imagepng($bitmap);
            $body = ob_get_clean();
            imagedestroy($bitmap);
        }
        $ticket = $this->postJson('/account/storage-reservations', ['operationId' => (string) Uuid::uuid7(), 'category' => $image ? 'image' : 'text', 'bytes' => strlen($body)])->assertOk()->json('reservation');
        $ticket = $this->call('PUT', '/account/storage-reservations/'.$ticket['id'].'/content', [], [], [], ['CONTENT_TYPE' => 'application/octet-stream', 'HTTP_ACCEPT' => 'application/json', 'CONTENT_LENGTH' => (string) strlen($body)], $body)->assertOk()->json('reservation');
        $id = $this->postJson($image ? '/media/images' : '/media/text', ['reservationId' => $ticket['id'], 'expectedVersion' => $ticket['version'], 'name' => $image ? 'canonical.png' : 'canonical.txt', 'locale' => null])->assertCreated()->json('artifact.id');
        $artifact = Artifact::findOrFail(Uuid::fromString($id)->getBytes());
        $proof = app(StorageReservations::class)->artifactCopyProof($owner, $id, (string) Uuid::uuid7());
        foreach (StorageReservation::query()->where('owner_id', $owner->id)->get() as $row) {
            $path = Storage::disk('local')->path($row->temporaryKey());
            rename($path, $path.'.source');
            copy($path.'.source', $path);
        }

        return [$owner, $id, $artifact, $proof];
    }

    private function offline(): void
    {
        config(['storage_admission.copy_recovery_enabled' => true, 'storage_admission.copy_recovery_target' => $this->target]);
        $this->artisan('down')->assertSuccessful();
    }

    private function recover($owner, $id, $proof, bool $apply = false, ?string $token = null): array
    {
        return app(StorageReservations::class)->recoverArtifactCopy($owner, $id, $proof, $this->target, $token, $apply, 'GH-230');
    }

    private function denied(\Closure $action, int $status = 409): void
    {
        $before = serialize(DB::table('storage_reservations')->orderBy('id')->get()->all());
        $audits = DB::table('audit_events')->count();
        try {
            $action();
            $this->fail('Unproven copy must remain unavailable.');
        } catch (HttpException $exception) {
            $this->assertSame($status, $exception->getStatusCode());
        }
        $this->assertSame($before, serialize(DB::table('storage_reservations')->orderBy('id')->get()->all()));
        $this->assertDatabaseCount('audit_events', $audits);
    }

    public function test_preview_does_not_mutate_and_reviewed_recovery_preserves_quota_references_and_authority(): void
    {
        [$owner, $id, $artifact, $proof] = $this->fixture();
        $this->get('/media/'.$id.'/content')->assertConflict();
        $accounts = serialize(DB::table('storage_accounts')->orderBy('scope')->orderBy('subject_key')->get()->all());
        $refs = serialize(DB::table('storage_references')->orderBy('reservation_id')->get()->all());
        $this->offline();
        $rows = serialize(DB::table('storage_reservations')->get()->all());
        $preview = $this->recover($owner, $id, $proof);
        $this->assertSame($rows, serialize(DB::table('storage_reservations')->get()->all()));
        $this->assertSame('eligible', $preview['outcome']);
        $this->assertSame('recovered', $this->recover($owner, $id, $proof, true, $preview['previewToken'])['outcome']);
        $this->denied(fn () => $this->recover($owner, $id, $proof, true, $preview['previewToken']));
        $this->assertSame($accounts, serialize(DB::table('storage_accounts')->orderBy('scope')->orderBy('subject_key')->get()->all()));
        $this->assertSame($refs, serialize(DB::table('storage_references')->orderBy('reservation_id')->get()->all()));
        $this->assertSame(2, (int) $artifact->fresh()->version);
        $this->assertDatabaseHas('audit_events', ['event_type' => 'storage.copy_recovered', 'actor_id' => null, 'resource_id' => $artifact->id]);
        $this->artisan('up');
        $this->get('/media/'.$id.'/content')->assertOk()->assertContent('Authenticated retained canonical content.');
        $this->get('/media/'.$id.'/content', ['Range' => 'bytes=0-12'])->assertStatus(206)->assertContent('Authenticated');
        $this->signedIn(User::factory()->create())->get('/media/'.$id.'/content')->assertNotFound();
    }

    public function test_recovery_requires_explicit_mode_matching_target_and_maintenance(): void
    {
        [$owner, $id, $artifact, $proof] = $this->fixture();
        $this->denied(fn () => $this->recover($owner, $id, $proof), 403);
        $this->offline();
        config(['storage_admission.copy_recovery_target' => (string) Uuid::uuid7()]);
        $this->denied(fn () => $this->recover($owner, $id, $proof), 403);
        config(['storage_admission.copy_recovery_target' => $this->target]);
        $this->artisan('up');
        $this->denied(fn () => $this->recover($owner, $id, $proof), 403);
    }

    public function test_tampered_proof_wrong_owner_and_missing_or_wrong_preview_are_refused(): void
    {
        [$owner, $id, $artifact, $proof] = $this->fixture();
        $other = User::factory()->create();
        $this->offline();
        $bad = $proof;
        $bad[10] = chr(ord($bad[10]) ^ 1);
        $this->denied(fn () => $this->recover($owner, $id, $bad));
        $this->denied(fn () => $this->recover($other, $id, $proof));
        $this->denied(fn () => $this->recover($owner, $id, $proof, true));
        $this->denied(fn () => $this->recover($owner, $id, $proof, true, str_repeat('0', 64)));
    }

    public function test_changed_canonical_bytes_same_size_are_not_accepted(): void
    {
        [$owner, $id, $artifact, $proof] = $this->fixture();
        $this->offline();
        file_put_contents(Storage::disk('local')->path($artifact->storage_key), str_repeat('x', $artifact->size_bytes));
        $this->denied(fn () => $this->recover($owner, $id, $proof));
    }

    public function test_stale_ledger_and_authority_cannot_use_an_old_source_proof(): void
    {
        [$owner, $id, $artifact, $proof] = $this->fixture();
        $this->offline();
        DB::table('storage_reservations')->where('id', $artifact->reservation_id)->increment('version');
        $this->denied(fn () => $this->recover($owner, $id, $proof));
        DB::table('storage_reservations')->where('id', $artifact->reservation_id)->decrement('version');
        DB::table('users')->where('id', $owner->id)->increment('session_generation');
        $this->denied(fn () => $this->recover($owner, $id, $proof));
    }

    public function test_image_source_and_canonical_payload_recover_together_and_corrupt_source_refuses_both(): void
    {
        [$owner, $id, $artifact, $proof] = $this->fixture(true);
        $this->offline();
        $source = StorageReservation::query()->where('owner_id', $owner->id)->where('id', '!=', $artifact->reservation_id)->sole();
        $path = Storage::disk('local')->path($source->temporaryKey());
        $body = file_get_contents($path);
        file_put_contents($path, str_repeat('x', strlen($body)));
        $this->denied(fn () => $this->recover($owner, $id, $proof));
        file_put_contents($path, $body);
        $preview = $this->recover($owner, $id, $proof);
        $this->assertSame(2, $preview['copies']);
        $this->recover($owner, $id, $proof, true, $preview['previewToken']);
        $this->artisan('up');
        $this->get('/media/'.$id.'/content')->assertOk();
        $this->postJson('/media/'.$id.'/retirement', ['expectedVersion' => 3])->assertOk()->assertJsonPath('outcome', 'deleted');
    }

    public function test_hardlink_symlink_and_other_writable_files_are_rejected(): void
    {
        [$owner, $id, $artifact, $proof] = $this->fixture();
        $this->offline();
        $path = Storage::disk('local')->path($artifact->storage_key);
        link($path, $path.'.link');
        $this->denied(fn () => $this->recover($owner, $id, $proof));
        unlink($path.'.link');
        chmod($path, 0666);
        $this->denied(fn () => $this->recover($owner, $id, $proof));
        chmod($path, 0644);
        rename($path, $path.'.copy');
        symlink($path.'.copy', $path);
        $this->denied(fn () => $this->recover($owner, $id, $proof));
    }

    public function test_path_replaced_after_preview_and_busy_receiver_are_refused_without_leaking_locks(): void
    {
        [$owner, $id, $artifact, $proof] = $this->fixture();
        $this->offline();
        $slot = app(StorageCapacity::class)->acquireReceiver();
        $this->denied(fn () => $this->recover($owner, $id, $proof), 429);
        fclose($slot);
        $preview = $this->recover($owner, $id, $proof);
        $path = Storage::disk('local')->path($artifact->storage_key);
        rename($path, $path.'.after-preview');
        copy($path.'.after-preview', $path);
        $this->denied(fn () => $this->recover($owner, $id, $proof, true, $preview['previewToken']));
        $held = app(StorageCapacity::class)->acquireReconciliationBarrier();
        foreach ($held as $file) {
            fclose($file);
        }
        $this->addToAssertionCount(1);
    }

    public function test_broken_source_cannot_export_retroactive_proof_and_operator_target_is_guarded(): void
    {
        [$owner, $id, $artifact, $proof] = $this->fixture();
        $this->denied(fn () => app(StorageReservations::class)->artifactCopyProof($owner, $id, (string) Uuid::uuid7()));
        $this->artisan('storage:copy-proof', ['owner' => $owner->getAuthIdentifier(), 'artifact' => $id, '--snapshot' => (string) Uuid::uuid7(), '--environment' => 'testing', '--database' => 'other'])->assertFailed();
    }

    public function test_preview_cannot_move_to_another_target_and_already_bound_source_is_not_rewritten(): void
    {
        [$owner, $id, $artifact, $proof] = $this->fixture();
        $this->offline();
        $preview = $this->recover($owner, $id, $proof);
        $this->target = (string) Uuid::uuid7();
        config(['storage_admission.copy_recovery_target' => $this->target]);
        $this->denied(fn () => $this->recover($owner, $id, $proof, true, $preview['previewToken']));
        $path = Storage::disk('local')->path($artifact->storage_key);
        unlink($path);
        rename($path.'.source', $path);
        $this->denied(fn () => $this->recover($owner, $id, $proof));
    }

    public function test_path_swap_during_validation_refuses_the_whole_transaction(): void
    {
        [$owner, $id, $artifact, $proof] = $this->fixture();
        $this->offline();
        app()->instance(StorageCapacity::class, new class extends StorageCapacity
        {
            private int $inspections = 0;

            public function inspectTemporary(string $key): array
            {
                if (++$this->inspections === 3) {
                    $path = Storage::disk('local')->path($key);
                    rename($path, $path.'.raced');
                    copy($path.'.raced', $path);
                }

                return parent::inspectTemporary($key);
            }
        });
        app()->forgetInstance(StorageReservations::class);
        $this->denied(fn () => $this->recover($owner, $id, $proof));
        $slot = app(StorageCapacity::class)->acquireImageProcessor();
        fclose($slot);
    }

    public function test_operator_command_previews_then_applies_a_private_proof_file(): void
    {
        [$owner, $id, $artifact, $proof] = $this->fixture();
        $this->offline();
        $path = Storage::disk('local')->path('operator-proof.json');
        file_put_contents($path, json_encode(['proof' => $proof], JSON_THROW_ON_ERROR));
        chmod($path, 0600);
        $arguments = ['owner' => $owner->getAuthIdentifier(), 'artifact' => $id, 'proof-file' => $path,
            '--target' => $this->target, '--review' => 'GH-27-copy', '--environment' => 'testing', '--database' => 'resumefolio_core_test'];
        $this->assertSame(0, Artisan::call('storage:recover-copy', $arguments));
        $preview = json_decode(Artisan::output(), true, 16, JSON_THROW_ON_ERROR);
        $this->assertSame('eligible', $preview['outcome']);
        $arguments['--apply'] = true;
        $arguments['--preview-token'] = $preview['previewToken'];
        $this->artisan('storage:recover-copy', $arguments)->assertSuccessful();
        $this->artisan('up');
        $this->get('/media/'.$id.'/content')->assertOk();
    }

    public function test_changed_references_and_other_application_key_cannot_authorize_recovery(): void
    {
        [$owner, $id, $artifact, $proof] = $this->fixture();
        $this->offline();
        $original = Crypt::getFacadeRoot();
        Crypt::swap(new Encrypter(random_bytes(32), 'AES-256-CBC'));
        try {
            $this->denied(fn () => $this->recover($owner, $id, $proof));
        } finally {
            Crypt::swap($original);
        }
        DB::table('storage_references')->where('reservation_id', $artifact->reservation_id)->delete();
        $this->denied(fn () => $this->recover($owner, $id, $proof));
    }
}
