<?php

namespace Tests\Feature;

use App\Models\Artifact;
use App\Models\StorageReservation;
use App\Models\User;
use App\Services\ImageNormalizer;
use App\Services\StorageCapacity;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Ramsey\Uuid\Uuid;
use Symfony\Component\Process\Process;
use Tests\Concerns\AuthenticatesAccounts;
use Tests\TestCase;

class PrivateImageArtifactTest extends TestCase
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

    private function image(string $kind = 'png', int $width = 8, int $height = 5): string
    {
        // Generate the truecolor boundary fixture outside PHPUnit's own 128-MiB
        // envelope. This does not lower the exercised 12-megapixel image limit.
        if ($kind === 'png' && $width * $height > 1000000) {
            $fixture = new Process([PHP_BINARY, '-d', 'memory_limit=192M', '-r', '$image = imagecreatetruecolor((int) $argv[1], (int) $argv[2]); imagefill($image, 0, 0, imagecolorallocate($image, 180, 35, 40)); imagepng($image);', (string) $width, (string) $height], timeout: 15);
            $fixture->mustRun();

            return $fixture->getOutput();
        }
        $image = imagecreatetruecolor($width, $height);
        imagefill($image, 0, 0, imagecolorallocate($image, 180, 35, 40));
        ob_start();
        match ($kind) {
            'jpg' => imagejpeg($image, null, 100), 'webp' => imagewebp($image, null, 85), default => imagepng($image)
        };
        $body = ob_get_clean();
        imagedestroy($image);

        return $body;
    }

    private function upload(string $body): array
    {
        $ticket = $this->postJson('/account/storage-reservations', ['operationId' => (string) Uuid::uuid7(), 'category' => 'image', 'bytes' => strlen($body)])->assertOk()->json('reservation');

        return $this->call('PUT', '/account/storage-reservations/'.$ticket['id'].'/content', [], [], [], ['CONTENT_TYPE' => 'application/octet-stream', 'HTTP_ACCEPT' => 'application/json', 'CONTENT_LENGTH' => (string) strlen($body)], $body)->assertOk()->json('reservation');
    }

    private function input(array $ticket, string $name = 'sample.png'): array
    {
        return ['reservationId' => $ticket['id'], 'expectedVersion' => $ticket['version'], 'name' => $name, 'locale' => null];
    }

    public function test_jpeg_png_webp_are_reencoded_before_becoming_private_and_replay_does_not_duplicate_work(): void
    {
        $this->signedIn(User::factory()->create());
        $charged = 0;
        foreach (['jpg' => 'image/jpeg', 'png' => 'image/png', 'webp' => 'image/webp'] as $kind => $mime) {
            $source = $this->image($kind).'<?php synthetic_trailing_payload(); ?>';
            $ticket = $this->upload($source);
            $input = $this->input($ticket, 'sample.'.$kind);
            $response = $this->postJson('/media/images', $input)->assertCreated()->assertJsonPath('artifact.state', 'usable')->assertJsonPath('artifact.detectedMime', $mime)->assertJsonPath('artifact.width', 8)->assertJsonPath('artifact.height', 5);
            $artifact = Artifact::query()->whereKey(Uuid::fromString($response->json('artifact.id'))->getBytes())->sole();
            $output = Storage::disk('local')->get($artifact->storage_key);
            $contentPath = '/media/'.$response->json('artifact.id').'/content';
            $this->get($contentPath)->assertOk()->assertHeader('Content-Type', $mime)->assertContent($output);
            $this->get($contentPath, ['Range' => 'bytes=0-7'])->assertStatus(206)->assertContent(substr($output, 0, 8));
            $this->assertStringNotContainsString('synthetic_trailing_payload', $output);
            $this->assertSame($mime, (new \finfo(FILEINFO_MIME_TYPE))->buffer($output));
            $this->assertSame(hash('sha256', $output, true), $artifact->sha256);
            $this->assertNotSame('reservations/'.$ticket['id'].'/payload', $artifact->storage_key);
            $charged += strlen($source) + strlen($output);
            $this->postJson('/media/images', $input)->assertOk()->assertJsonPath('artifact.id', $response->json('artifact.id'));
            $this->deleteJson('/account/storage-reservations/'.$ticket['id'])->assertConflict();
        }
        $this->assertDatabaseCount('artifacts', 3);
        $this->assertDatabaseCount('image_admissions', 3);
        $this->assertDatabaseCount('storage_reservations', 6);
        $this->assertDatabaseCount('storage_references', 6);
        $this->assertDatabaseHas('storage_accounts', ['scope' => 'global', 'used_bytes' => $charged, 'reserved_bytes' => 0]);
    }

    public function test_extension_magic_size_and_pixel_limit_are_enforced_before_normalization(): void
    {
        $this->signedIn(User::factory()->create());
        $png = $this->upload($this->image());
        $this->postJson('/media/images', $this->input($png, 'wrong.jpg'))->assertUnprocessable();
        $this->postJson('/media/images', $this->input($png, '../sample.png'))->assertUnprocessable();
        $svg = $this->upload('<svg xmlns="http://www.w3.org/2000/svg"><script>sample()</script></svg>');
        $this->postJson('/media/images', $this->input($svg))->assertUnprocessable();
        $ihdr = pack('NNCCCCC', 4001, 3000, 8, 2, 0, 0, 0);
        $huge = "\x89PNG\r\n\x1a\n".pack('N', strlen($ihdr)).'IHDR'.$ihdr.pack('N', crc32('IHDR'.$ihdr));
        $ticket = $this->upload($huge);
        $this->postJson('/media/images', $this->input($ticket))->assertUnprocessable();
        $this->postJson('/account/storage-reservations', ['operationId' => (string) Uuid::uuid7(), 'category' => 'image', 'bytes' => 10485761])->assertUnprocessable();
        $this->assertDatabaseCount('artifacts', 0);
    }

    public function test_header_only_corruption_never_becomes_usable_or_retries_automatically(): void
    {
        $this->signedIn(User::factory()->create());
        $valid = $this->image();
        $ticket = $this->upload(substr($valid, 0, 33));
        $this->postJson('/media/images', $this->input($ticket))->assertUnprocessable();
        $this->assertDatabaseMissing('artifacts', ['state' => 'usable']);
        $this->assertDatabaseHas('image_admissions', ['state' => 'failed']);
        $count = StorageReservation::query()->count();
        $this->postJson('/media/images', $this->input($ticket))->assertConflict();
        $this->assertSame($count, StorageReservation::query()->count());
    }

    public function test_cross_user_administrator_stale_and_incomplete_tickets_cannot_admit_images(): void
    {
        $owner = User::factory()->create();
        $this->signedIn($owner);
        $ticket = $this->upload($this->image());
        foreach ([User::factory()->create(), User::factory()->administrator()->create()] as $other) {
            $this->signedIn($other, $other->is_admin)->postJson('/media/images', $this->input($ticket))->assertNotFound();
        }
        $this->signedIn($owner)->postJson('/media/images', [...$this->input($ticket), 'expectedVersion' => 1])->assertConflict();
        $incomplete = $this->postJson('/account/storage-reservations', ['operationId' => (string) Uuid::uuid7(), 'category' => 'image', 'bytes' => 500])->json('reservation');
        $this->postJson('/media/images', $this->input($incomplete))->assertConflict();
        $this->assertDatabaseCount('artifacts', 0);
    }

    public function test_completed_image_replay_cannot_change_name_locale_or_original_version(): void
    {
        $this->signedIn(User::factory()->create());
        $ticket = $this->upload($this->image());
        $this->postJson('/media/images', $this->input($ticket))->assertCreated();
        foreach ([['name' => 'different.png'], ['locale' => 'de'], ['expectedVersion' => 99]] as $change) {
            $this->postJson('/media/images', [...$this->input($ticket), ...$change])->assertConflict();
        }
        $this->assertDatabaseCount('artifacts', 1);
        $this->assertDatabaseCount('storage_reservations', 2);
    }

    public function test_exif_orientation_is_applied_and_metadata_removed(): void
    {
        $this->signedIn(User::factory()->create());
        $jpeg = $this->image('jpg', 80, 40);
        $tiff = 'II'.pack('vV', 42, 8).pack('v', 1).pack('vvVv', 0x0112, 3, 1, 6)."\0\0".pack('V', 0);
        $exif = "Exif\0\0".$tiff;
        $source = substr($jpeg, 0, 2)."\xff\xe1".pack('n', strlen($exif) + 2).$exif.substr($jpeg, 2);
        $ticket = $this->upload($source);
        $this->postJson('/media/images', $this->input($ticket, 'oriented.jpg'))->assertCreated()->assertJsonPath('artifact.width', 40)->assertJsonPath('artifact.height', 80);
        $artifact = Artifact::query()->sole();
        $this->assertStringNotContainsString("Exif\0\0", Storage::disk('local')->get($artifact->storage_key));
    }

    public function test_png_and_webp_transparency_survives_normalization(): void
    {
        $this->signedIn(User::factory()->create());
        foreach (['png', 'webp'] as $kind) {
            $image = imagecreatetruecolor(3, 2);
            imagealphablending($image, false);
            imagesavealpha($image, true);
            imagefill($image, 0, 0, imagecolorallocatealpha($image, 0, 0, 0, 127));
            imagesetpixel($image, 1, 1, imagecolorallocatealpha($image, 180, 35, 40, 0));
            ob_start();
            $kind === 'png' ? imagepng($image) : imagewebp($image, null, 85);
            $source = ob_get_clean();
            imagedestroy($image);
            $ticket = $this->upload($source);
            $response = $this->postJson('/media/images', $this->input($ticket, 'transparent.'.$kind))->assertCreated();
            $artifact = Artifact::query()->whereKey(Uuid::fromString($response->json('artifact.id'))->getBytes())->sole();
            $decoded = imagecreatefromstring(Storage::disk('local')->get($artifact->storage_key));
            $this->assertGreaterThanOrEqual(120, (imagecolorat($decoded, 0, 0) >> 24) & 127);
            $this->assertSame(0, (imagecolorat($decoded, 1, 1) >> 24) & 127);
            imagedestroy($decoded);
        }
    }

    public function test_png_and_webp_exif_orientation_is_applied_before_metadata_is_removed(): void
    {
        $this->signedIn(User::factory()->create());
        $tiff = 'II'.pack('vV', 42, 8).pack('v', 1).pack('vvVv', 0x0112, 3, 1, 6)."\0\0".pack('V', 0);
        $png = $this->image();
        $png = substr($png, 0, 33).pack('N', strlen($tiff)).'eXIf'.$tiff.pack('N', crc32('eXIf'.$tiff)).substr($png, 33);
        $webp = $this->image('webp');
        $extended = 'VP8X'.pack('V', 10)."\x08\0\0\0".substr(pack('V', 7), 0, 3).substr(pack('V', 4), 0, 3);
        $chunks = $extended.substr($webp, 12).'EXIF'.pack('V', strlen($tiff)).$tiff;
        $webp = 'RIFF'.pack('V', strlen($chunks) + 4).'WEBP'.$chunks;
        foreach (['png' => $png, 'webp' => $webp] as $kind => $source) {
            $ticket = $this->upload($source);
            $response = $this->postJson('/media/images', $this->input($ticket, 'oriented.'.$kind))->assertCreated()->assertJsonPath('artifact.width', 5)->assertJsonPath('artifact.height', 8);
            $artifact = Artifact::query()->whereKey(Uuid::fromString($response->json('artifact.id'))->getBytes())->sole();
            $this->assertStringNotContainsString($tiff, Storage::disk('local')->get($artifact->storage_key));
        }
    }

    public function test_twelve_megapixel_boundary_is_accepted_and_animation_is_not_silently_flattened(): void
    {
        $this->signedIn(User::factory()->create());
        $ticket = $this->upload($this->image('png', 4000, 3000));
        $this->postJson('/media/images', $this->input($ticket))->assertCreated()->assertJsonPath('artifact.width', 4000)->assertJsonPath('artifact.height', 3000);
        $png = $this->image();
        $animation = pack('NN', 2, 0);
        $apng = substr($png, 0, 33).pack('N', 8).'acTL'.$animation.pack('N', crc32('acTL'.$animation)).substr($png, 33);
        $ticket = $this->upload($apng);
        $this->postJson('/media/images', $this->input($ticket))->assertUnprocessable();
        $this->assertDatabaseCount('artifacts', 1);
    }

    public function test_kernel_processing_slot_denies_another_conversion_without_staging_it(): void
    {
        $this->signedIn(User::factory()->create());
        $ticket = $this->upload($this->image());
        $held = app(StorageCapacity::class)->acquireImageProcessor();
        try {
            $this->postJson('/media/images', $this->input($ticket))->assertStatus(429);
        } finally {
            fclose($held);
        }
        $this->assertDatabaseCount('image_admissions', 0);
        $this->assertDatabaseCount('storage_reservations', 1);
    }

    public function test_revocation_after_staging_prevents_usable_output_and_retains_uncertain_capacity(): void
    {
        $owner = User::factory()->create();
        $this->signedIn($owner);
        $source = $this->image();
        $ticket = $this->upload($source);
        $normalizer = app(ImageNormalizer::class);
        app()->instance(ImageNormalizer::class, new class($normalizer, $owner) extends ImageNormalizer
        {
            public function __construct(private ImageNormalizer $real, private User $owner) {}

            public function normalize($input, string $expectedHash): array
            {
                $result = $this->real->normalize($input, $expectedHash);
                DB::table('users')->where('id', $this->owner->id)->update(['session_generation' => 2]);

                return $result;
            }
        });
        $this->postJson('/media/images', $this->input($ticket))->assertForbidden();
        $this->assertDatabaseMissing('artifacts', ['state' => 'usable']);
        $this->assertDatabaseHas('image_admissions', ['state' => 'failed']);
        $this->assertDatabaseHas('storage_accounts', ['scope' => 'global', 'used_bytes' => strlen($source), 'reserved_bytes' => 10485760]);
    }

    public function test_oversized_codec_output_is_rejected_and_the_live_worker_is_reaped(): void
    {
        $this->signedIn(User::factory()->create());
        $ticket = $this->upload($this->image());
        // Trusted synthetic process fixture: emit over the cap, then stay alive
        // so the test proves termination rather than merely observing normal exit.
        $binary = Storage::disk('local')->path('oversize-codec.php');
        file_put_contents($binary, <<<'PHP'
#!/usr/local/bin/php
<?php
file_put_contents(__DIR__.'/codec.pid', (string) getmypid());
for ($index = 0; $index < 176; $index++) {
    fwrite(STDOUT, str_repeat('x', 65536));
}
sleep(30);
PHP);
        chmod($binary, 0700);
        config(['image_admission.php_binary' => $binary]);
        $this->postJson('/media/images', $this->input($ticket))->assertUnprocessable();
        $pid = (int) Storage::disk('local')->get('codec.pid');
        $this->assertGreaterThan(1, $pid);
        $this->assertFalse(posix_kill($pid, 0), 'The codec process must be terminated and reaped.');
        $this->assertDatabaseMissing('artifacts', ['state' => 'usable']);
        $this->assertDatabaseHas('image_admissions', ['state' => 'failed']);
    }
}
