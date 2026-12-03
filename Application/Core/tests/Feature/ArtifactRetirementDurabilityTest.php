<?php

namespace Tests\Feature;

use App\Models\Artifact;
use App\Models\Profile;
use App\Models\User;
use App\Services\ResumeDrafts;
use App\Services\StorageCapacity;
use App\Services\StorageContentReceiver;
use App\Services\StorageReservations;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Ramsey\Uuid\Uuid;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Symfony\Component\Process\InputStream;
use Symfony\Component\Process\Process;
use Tests\Concerns\AuthenticatesAccounts;
use Tests\Support\AvFixture;
use Tests\Support\PdfFixture;
use Tests\TestCase;

// Real commits and separate processes: transaction-wrapped fixtures cannot prove this boundary.
class ArtifactRetirementDurabilityTest extends TestCase
{
    use AuthenticatesAccounts;

    public function test_kill_after_unlink_preserves_committed_fence_and_refunds_once_on_retry(): void
    {
        $this->exercise('unlink');
    }

    public function test_killed_image_parent_is_excluded_while_alive_then_fenced_and_reclaimed(): void
    {
        $this->exercise('stage');
    }

    public function test_actual_selection_racing_retirement_keeps_either_the_reference_or_the_retirement(): void
    {
        $this->exercise('race');
    }

    public function test_pdf_stage_is_committed_and_a_killed_parent_can_be_retired_without_restarting_validation(): void
    {
        $this->exercise('pdf-stage');
    }

    public function test_av_stage_is_committed_and_a_killed_parent_is_fenced_before_cleanup(): void
    {
        $this->exercise('av-stage');
    }

    private function exercise(string $action): void
    {
        $this->assertSame('resumefolio_core_test', DB::selectOne('SELECT DATABASE() AS name')->name);
        app()->instance(StorageCapacity::class, new class extends StorageCapacity
        {
            public function snapshot(): array
            {
                return ['free' => 80 * 1024 ** 3, 'total' => 100 * 1024 ** 3];
            }
        });
        $owner = User::factory()->create();
        $context = $this->contextFor($owner);
        $service = app(StorageReservations::class);
        $disk = Storage::disk('local');
        $processes = [];
        $streams = [];
        $unrelated = 'retirement-tests/'.Uuid::uuid7().'/unrelated.txt';
        $disk->put($unrelated, 'Retain unrelated bytes');
        try {
            $body = 'Crash fixture bytes';
            if ($action === 'av-stage') {
                $body = AvFixture::mp3();
            }
            if ($action === 'pdf-stage') {
                $body = PdfFixture::body();
            }
            if ($action === 'stage') {
                $image = imagecreatetruecolor(8, 5);
                ob_start();
                imagepng($image);
                $body = ob_get_clean();
                imagedestroy($image);
            }
            $source = $service->reserve($owner, $context, (string) Uuid::uuid7(), $action === 'av-stage' ? 'audio' : ($action === 'pdf-stage' ? 'pdf' : ($action === 'stage' ? 'image' : 'text')), strlen($body));
            $sourceId = (string) Uuid::fromBytes($source->id);
            $input = fopen('php://memory', 'w+b');
            fwrite($input, $body);
            rewind($input);
            $source = app(StorageContentReceiver::class)->receive($owner, $context, $sourceId, $input, strlen($body));
            fclose($input);
            $artifactId = null;
            if (! in_array($action, ['stage', 'pdf-stage', 'av-stage'], true)) {
                $artifactId = $service->admitText($owner, $context, $sourceId, $source->version, 'crash-fixture.txt', null)['artifact']['id'];
            }
            $profile = Profile::query()->where('owner_id', $owner->id)->sole();
            $resume = app(ResumeDrafts::class)->create($owner, 'Race fixture', 'en', (int) $profile->version, [], $context);
            foreach ($action === 'race' ? ['select', 'retire'] : [$action] as $workerAction) {
                $stream = new InputStream;
                $process = new Process([PHP_BINARY, base_path('tests/Support/artifact-lifecycle-worker.php')], base_path(), null, $stream, 20);
                $process->start();
                $stream->write(json_encode(['action' => $workerAction, 'user' => $owner->getAuthIdentifier(), 'source' => $sourceId,
                    'sourceVersion' => $source->version, 'artifact' => $artifactId, 'resume' => $resume,
                    'context' => [(int) $owner->session_generation, hash('sha256', $owner->password_hash), '', now()->timestamp, now()->timestamp, now()->timestamp]], JSON_THROW_ON_ERROR)."\n");
                $processes[] = $process;
                $streams[] = $stream;
                $this->assertTrue($process->waitUntil(fn ($type, $output) => str_contains($output, 'ready')), $process->getErrorOutput());
            }
            foreach ($streams as $stream) {
                $stream->write("go\n");
            }
            if ($action === 'race') {
                foreach ($streams as $stream) {
                    $stream->close();
                }
                foreach ($processes as $process) {
                    $this->assertSame(0, $process->wait(), $process->getErrorOutput());
                }
                $artifact = Artifact::query()->where('owner_id', $owner->id)->sole();
                if ($artifact->state === 'usable') {
                    $this->assertStringContainsString('selected', $processes[0]->getOutput());
                    $this->assertStringContainsString('denied:409', $processes[1]->getOutput());
                    $this->assertSame(1, DB::table('resume_artifacts')->where('owner_id', $owner->id)->count());
                    $disk->assertExists($source->temporaryKey());
                } else {
                    $this->assertSame('deleted', $artifact->state);
                    $this->assertStringContainsString('denied:422', $processes[0]->getOutput());
                    $this->assertSame(0, DB::table('resume_artifacts')->where('owner_id', $owner->id)->count());
                    $disk->assertMissing($source->temporaryKey());
                }
            } else {
                $process = $processes[0];
                $this->assertTrue($process->waitUntil(fn ($type, $output) => str_contains($output, 'crash-point')), $process->getErrorOutput());
                $artifact = Artifact::query()->where('owner_id', $owner->id)->sole();
                $artifactId = (string) Uuid::fromBytes($artifact->id);
                if ($action === 'unlink') {
                    $disk->assertMissing($source->temporaryKey());
                    $this->assertSame('deleting', $artifact->state);
                    $this->assertSame(1, DB::table('artifact_retirements')->where('owner_id', $owner->id)->count());
                    $this->assertSame('uncertain', $source->fresh()->state);
                    $this->assertSame(strlen($body), (int) DB::table('storage_accounts')->where('scope', 'user')->where('subject_key', $owner->getAuthIdentifier())->sole()->used_bytes);
                } else {
                    try {
                        $service->retireArtifact($owner, $context, $artifactId, 1, true);
                        $this->fail('Live image parent must exclude retirement.');
                    } catch (HttpException $exception) {
                        $this->assertSame(429, $exception->getStatusCode());
                    }
                    $this->assertSame('preparing', DB::table($action === 'av-stage' ? 'av_admissions' : ($action === 'pdf-stage' ? 'pdf_admissions' : 'image_admissions'))->where('owner_id', $owner->id)->sole()->state);
                }
                $process->signal(9);
                $process->wait();
                $this->assertSame('deleted', $service->retireArtifact($owner, $context, $artifactId, 1, true)['outcome']);
                $this->assertSame('deleted', $service->retireArtifact($owner, $context, $artifactId, 1, true)['outcome']);
                $account = DB::table('storage_accounts')->where('scope', 'user')->where('subject_key', $owner->getAuthIdentifier())->sole();
                $this->assertSame(0, (int) $account->used_bytes);
                $this->assertSame(0, (int) $account->reserved_bytes);
                $this->assertSame(1, DB::table('audit_events')->where('actor_id', $owner->id)->where('event_type', 'storage.artifact_retired')->count());
            }
            $this->assertSame('Retain unrelated bytes', $disk->get($unrelated));
        } finally {
            foreach ($processes as $process) {
                $process->stop();
            }
            foreach ($streams as $stream) {
                $stream->close();
            }
            $keys = DB::table('storage_reservations')->where('owner_id', $owner->id)->pluck('id');
            DB::transaction(function () use ($owner) {
                $global = DB::table('storage_accounts')->where('scope', 'global')->where('subject_key', 'core')->lockForUpdate()->sole();
                $account = DB::table('storage_accounts')->where('scope', 'user')->where('subject_key', $owner->getAuthIdentifier())->lockForUpdate()->first();
                if ($account) {
                    DB::table('storage_accounts')->where('scope', 'global')->where('subject_key', 'core')->update(['used_bytes' => (int) $global->used_bytes - (int) $account->used_bytes,
                        'reserved_bytes' => (int) $global->reserved_bytes - (int) $account->reserved_bytes, 'version' => (int) $global->version + 1]);
                }
                DB::table('artifact_retirements')->where('owner_id', $owner->id)->delete();
                DB::table('resume_artifacts')->where('owner_id', $owner->id)->delete();
                DB::table('resume_drafts')->where('owner_id', $owner->id)->delete();
                DB::table('resumes')->where('owner_id', $owner->id)->delete();
                DB::table('storage_references')->where('owner_id', $owner->id)->delete();
                DB::table('av_admissions')->where('owner_id', $owner->id)->delete();
                DB::table('pdf_admissions')->where('owner_id', $owner->id)->delete();
                DB::table('image_admissions')->where('owner_id', $owner->id)->delete();
                DB::table('artifacts')->where('owner_id', $owner->id)->delete();
                DB::table('storage_reservations')->where('owner_id', $owner->id)->delete();
                DB::table('storage_accounts')->where('scope', 'user')->where('subject_key', $owner->getAuthIdentifier())->delete();
                DB::table('audit_events')->where('actor_id', $owner->id)->delete();
                DB::table('profiles')->where('owner_id', $owner->id)->delete();
                DB::table('users')->where('id', $owner->id)->delete();
            });
            foreach ($keys as $key) {
                $disk->deleteDirectory('reservations/'.Uuid::fromBytes($key));
            }
            $disk->delete($unrelated);
        }
    }
}
