<?php

namespace Tests\Feature;

use App\Models\Artifact;
use App\Models\Profile;
use App\Models\Resume;
use App\Models\User;
use App\Services\StorageCapacity;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;
use Ramsey\Uuid\Uuid;
use Tests\Concerns\AuthenticatesAccounts;
use Tests\Support\AvFixture;
use Tests\Support\PdfFixture;
use Tests\TestCase;

class IntegratedPrivateMediaTest extends TestCase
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

    private function image(string $extension): string
    {
        $image = imagecreatetruecolor(16, 10);
        imagefill($image, 0, 0, imagecolorallocate($image, 35, 90, 160));
        ob_start();
        match ($extension) {
            'jpg' => imagejpeg($image), 'webp' => imagewebp($image), default => imagepng($image)
        };
        $body = ob_get_clean();
        imagedestroy($image);

        return $body;
    }

    private function assertBytes(string $path, string $body, bool $streamed, int $status = 200, array $headers = []): void
    {
        $response = $this->get($path, $headers)->assertStatus($status)->assertHeader('Cache-Control', 'no-store, private')->assertHeader('X-Content-Type-Options', 'nosniff');
        if ($streamed) {
            $response->assertStreamedContent($body);
        } else {
            $response->assertContent($body);
        }
    }

    public function test_all_admitted_kinds_share_one_private_draft_and_release_only_after_unselection(): void
    {
        $owner = User::factory()->create();
        $this->signedIn($owner);
        $baseline = (int) DB::table('storage_accounts')->where('scope', 'global')->value('used_bytes');
        $charged = 0;
        $files = [];
        $fixtures = [
            ['txt', 'text', '/media/text', 'text/plain', 'Synthetic UTF-8 evidence'],
            ['md', 'text', '/media/text', 'text/plain', '# Synthetic Markdown'],
            ['jpg', 'image', '/media/images', 'image/jpeg', $this->image('jpg')],
            ['png', 'image', '/media/images', 'image/png', $this->image('png')],
            ['webp', 'image', '/media/images', 'image/webp', $this->image('webp')],
            ['pdf', 'pdf', '/media/pdfs', 'application/pdf', PdfFixture::body()],
            ['mp3', 'audio', '/media/av', 'audio/mpeg', AvFixture::mp3()],
            ['mp4', 'video', '/media/av', 'video/mp4', AvFixture::encode('mp4', withAudio: true)],
            ['webm', 'video', '/media/av', 'video/webm', AvFixture::encode('webm', withAudio: true)],
        ];
        foreach ($fixtures as [$extension, $category, $admit, $mime, $body]) {
            // Pace a realistic multi-upload journey without bypassing rate middleware.
            $this->travel(15)->seconds();
            $ticket = $this->postJson('/account/storage-reservations', ['operationId' => (string) Uuid::uuid7(), 'category' => $category, 'bytes' => strlen($body)])->assertOk()->json('reservation');
            $ticket = $this->call('PUT', '/account/storage-reservations/'.$ticket['id'].'/content', [], [], [], ['CONTENT_TYPE' => 'application/octet-stream', 'HTTP_ACCEPT' => 'application/json', 'CONTENT_LENGTH' => (string) strlen($body)], $body)->assertOk()->json('reservation');
            $artifact = $this->postJson($admit, ['reservationId' => $ticket['id'], 'expectedVersion' => $ticket['version'], 'name' => 'integrated.'.$extension, 'locale' => null])->assertCreated()->assertJsonPath('artifact.detectedMime', $mime)->json('artifact');
            $record = Artifact::query()->whereKey(Uuid::fromString($artifact['id'])->getBytes())->sole();
            $canonical = $category === 'image' ? Storage::disk('local')->get($record->storage_key) : $body;
            $charged += strlen($body) + ($category === 'image' ? strlen($canonical) : 0);
            $streamed = in_array($category, ['audio', 'video'], true);
            $content = '/media/'.$artifact['id'].'/content';
            $this->assertBytes($content, $canonical, $streamed);
            $this->assertBytes($content, substr($canonical, 0, 8), $streamed, 206, ['Range' => 'bytes=0-7']);
            $this->head($content)->assertOk()->assertContent('')->assertHeader('Content-Length', (string) strlen($canonical));
            $this->get('/storage/'.$artifact['id'])->assertNotFound();
            $this->assertSame(hash('sha256', $canonical, true), $record->sha256);
            $files[] = ['id' => $artifact['id'], 'version' => $artifact['version'], 'body' => $canonical, 'streamed' => $streamed];
        }
        $this->travel(61)->seconds();
        $link = $this->postJson('/media/youtube', ['url' => 'https://youtu.be/M7lc1UVf-VE?si=discard', 'name' => 'Integrated external evidence', 'locale' => null])->assertCreated()->json('link.id');
        $ids = array_column($files, 'id');
        $profile = Profile::query()->where('owner_id', $owner->id)->sole();
        $this->post('/resumes', ['title' => 'All-format synthetic acceptance', 'locale' => 'en', 'expectedSourceVersion' => $profile->version, 'selectedEntryIds' => []])->assertRedirect();
        $resume = (string) Uuid::fromBytes(Resume::query()->where('owner_id', $owner->id)->sole()->id);
        $path = '/resumes/'.$resume.'/drafts/en';
        $this->post('/resumes/'.$resume.'/drafts', ['locale' => 'de', 'expectedSourceVersion' => $profile->version, 'selectedEntryIds' => []])->assertRedirect();
        $this->patch($path, ['expectedVersion' => 1, 'entries' => [], 'selectedArtifactIds' => $ids, 'selectedYoutubeIds' => [$link]])->assertRedirect();
        $this->get($path)->assertInertia(fn (Assert $page) => $page->where('draft.selectedArtifactIds', $ids)->where('draft.selectedYoutubeIds', [$link])->etc());
        $this->patchJson($path, ['expectedVersion' => 1, 'entries' => [], 'selectedArtifactIds' => [], 'selectedYoutubeIds' => []])->assertConflict();
        foreach ($files as $file) {
            $this->assertBytes($path.'/media/'.$file['id'].'/content', $file['body'], $file['streamed']);
            $this->get('/resumes/'.$resume.'/drafts/de/media/'.$file['id'].'/content')->assertNotFound();
            $this->postJson('/media/'.$file['id'].'/retirement', ['expectedVersion' => $file['version']])->assertConflict();
        }
        $this->get($path.'/youtube/'.$link)->assertOk();
        $this->get('/resumes/'.$resume.'/drafts/de/youtube/'.$link)->assertNotFound();
        $this->postJson('/media/youtube/'.$link.'/retirement', ['expectedVersion' => 1])->assertConflict();
        $this->assertSame($baseline + $charged, (int) DB::table('storage_accounts')->where('scope', 'global')->value('used_bytes'));
        foreach ([User::factory()->create(), User::factory()->administrator()->create()] as $other) {
            $this->signedIn($other, $other->is_admin);
            foreach ($files as $file) {
                $this->get('/media/'.$file['id'])->assertNotFound();
                $this->get('/media/'.$file['id'].'/content', ['Range' => 'bytes=0-7'])->assertNotFound();
                $this->head($path.'/media/'.$file['id'].'/content')->assertNotFound();
            }
            $this->get('/media/youtube/'.$link)->assertNotFound();
            $this->get($path.'/youtube/'.$link)->assertNotFound();
        }
        $this->signedIn($owner);
        DB::table('users')->where('id', $owner->id)->update(['session_generation' => 2]);
        foreach ($files as $file) {
            $this->get('/media/'.$file['id'].'/content')->assertRedirect('/login');
        }
        $this->get('/media/youtube/'.$link)->assertRedirect('/login');
        $this->signedIn($owner->fresh());
        $this->travel(61)->seconds();
        $this->patch($path, ['expectedVersion' => 2, 'entries' => [], 'selectedArtifactIds' => [], 'selectedYoutubeIds' => []])->assertRedirect();
        foreach ($files as $file) {
            $this->get($path.'/media/'.$file['id'].'/content')->assertNotFound();
            $this->assertBytes('/media/'.$file['id'].'/content', $file['body'], $file['streamed']);
            $this->postJson('/media/'.$file['id'].'/retirement', ['expectedVersion' => $file['version']])->assertOk()->assertJsonPath('outcome', 'deleted');
            $this->get('/media/'.$file['id'].'/content')->assertNotFound();
        }
        $this->postJson('/media/youtube/'.$link.'/retirement', ['expectedVersion' => 1])->assertOk()->assertJsonPath('link.state', 'retired');
        $this->get('/media/youtube/'.$link)->assertNotFound();
        $this->assertDatabaseCount('resume_artifacts', 0);
        $this->assertDatabaseCount('resume_youtube_links', 0);
        $this->assertSame($baseline, (int) DB::table('storage_accounts')->where('scope', 'global')->value('used_bytes'));
        $this->assertSame(0, (int) DB::table('storage_accounts')->where('scope', 'user')->where('subject_key', $owner->getAuthIdentifier())->value('reserved_bytes'));
        $this->assertSame((int) $profile->version, (int) $profile->fresh()->version);
        $this->assertSame(0, DB::table('audit_events')->where('actor_id', $owner->id)->where('event_type', 'like', '%publish%')->count());
    }
}
