<?php

namespace Tests\Feature;

use App\Models\Profile;
use App\Models\User;
use App\Models\YoutubeLink;
use App\Services\PrivateYoutube;
use App\Services\ResumeDrafts;
use App\Services\StorageCapacity;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;
use Ramsey\Uuid\Uuid;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\Concerns\AuthenticatesAccounts;
use Tests\TestCase;

class PrivateYoutubeTest extends TestCase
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

    public function test_private_link_is_canonical_and_saving_never_contacts_the_provider(): void
    {
        Http::preventStrayRequests();
        $this->signedIn(User::factory()->create());
        $response = $this->postJson('/media/youtube', ['url' => 'https://youtu.be/M7lc1UVf-VE?si=discard', 'name' => 'External demo', 'locale' => 'en'])
            ->assertCreated()->assertJsonPath('link.url', 'https://www.youtube.com/watch?v=M7lc1UVf-VE')->assertJsonPath('link.state', 'saved');
        $id = $response->json('link.id');
        $this->get('/media/youtube/'.$id)->assertOk()->assertHeader('Cache-Control', 'no-store, private');
        $this->assertDatabaseCount('storage_reservations', 0);
        Http::assertNothingSent();
        $this->postJson('/media/youtube', ['url' => 'https://www.youtube.com/watch?v=M7lc1UVf-VE', 'name' => 'External demo', 'locale' => 'en'])->assertOk()->assertJsonPath('link.id', $id);
        $this->postJson('/media/youtube', ['url' => 'https://youtu.be/M7lc1UVf-VE', 'name' => 'Changed label', 'locale' => 'en'])->assertConflict();
        $this->assertDatabaseCount('youtube_links', 1);
        $this->assertDatabaseCount('resume_youtube_links', 0);
        $this->get('/media/youtube/'.$id)->assertInertia(fn (Assert $page) => $page->component('YoutubePreview')->where('link.embedUrl', 'https://www.youtube-nocookie.com/embed/M7lc1UVf-VE?autoplay=0&rel=0')->etc());
    }

    public function test_url_allowlist_rejects_host_confusion_scripts_redirects_playlists_and_encoded_input(): void
    {
        foreach (['https://www.youtube.com/watch?v=M7lc1UVf-VE', 'https://youtube.com/shorts/M7lc1UVf-VE', 'https://m.youtube.com/embed/M7lc1UVf-VE', 'https://youtu.be/M7lc1UVf-VE?t=20&si=sharing'] as $url) {
            $this->assertSame('M7lc1UVf-VE', PrivateYoutube::videoId($url));
        }
        foreach (['http://youtube.com/watch?v=M7lc1UVf-VE', 'javascript:alert(1)', '//youtube.com/watch?v=M7lc1UVf-VE', 'https://youtube.com.evil.test/watch?v=M7lc1UVf-VE',
            'https://youtube.com@evil.test/watch?v=M7lc1UVf-VE', 'https://evil@youtube.com/watch?v=M7lc1UVf-VE', 'https://youtube.com:443/watch?v=M7lc1UVf-VE',
            'https://youtube.com/watch?v=M7lc1UVf-VE#fragment', 'https://youtube.com/watch?v=M7lc1UVf-VE&v=AAAAAAAAAAA', 'https://youtube.com/watch?v[]=M7lc1UVf-VE',
            'https://youtube.com/watch?v=M7lc1UVf-VE&list=playlist', 'https://youtube.com/redirect?q=evil', 'https://youtu.be/M7lc1UVf-VE/extra',
            'https://youtube.com/watch?v=%4D7lc1UVf-VE', "https://youtube.com/watch?v=M7lc1UVf-VE\n", 'https://127.0.0.1/watch?v=M7lc1UVf-VE'] as $url) {
            try {
                PrivateYoutube::videoId($url);
                $this->fail('Unsafe or unsupported URL accepted: '.$url);
            } catch (HttpException $exception) {
                $this->assertSame(422, $exception->getStatusCode());
            }
        }
        $this->signedIn(User::factory()->create());
        $this->postJson('/media/youtube', ['url' => 'https://evil.test/watch?v=M7lc1UVf-VE', 'name' => 'Bad', 'locale' => null])->assertUnprocessable();
        $this->postJson('/media/youtube', ['url' => 'https://youtu.be/M7lc1UVf-VE', 'name' => 'Bad', 'locale' => null, 'embedUrl' => 'https://evil.test'])->assertUnprocessable();
        $this->assertDatabaseCount('youtube_links', 0);
    }

    private function saveLink(?string $locale = 'en'): string
    {
        return $this->postJson('/media/youtube', ['url' => 'https://youtu.be/M7lc1UVf-VE', 'name' => 'External demo', 'locale' => $locale])->assertCreated()->json('link.id');
    }

    private function draft(User $owner): string
    {
        $profile = Profile::query()->where('owner_id', $owner->id)->sole();
        $id = app(ResumeDrafts::class)->create($owner, 'External evidence', 'en', (int) $profile->version, [], $this->contextFor($owner));

        return '/resumes/'.$id.'/drafts/en';
    }

    public function test_foreign_administrator_guest_and_revoked_sessions_cannot_read_or_remove_links(): void
    {
        $owner = User::factory()->create();
        $this->signedIn($owner);
        $id = $this->saveLink();
        foreach ([User::factory()->create(), User::factory()->administrator()->create()] as $other) {
            $this->signedIn($other, $other->is_admin);
            $this->get('/media/youtube/'.$id)->assertNotFound();
            $this->postJson('/media/youtube/'.$id.'/retirement', ['expectedVersion' => 1])->assertNotFound();
            $this->get('/workspace/media')->assertInertia(fn (Assert $page) => $page->where('youtubeLinks', [])->etc());
        }
        $this->signedIn($owner);
        DB::table('users')->where('id', $owner->id)->update(['session_generation' => 2]);
        $this->get('/media/youtube/'.$id)->assertRedirect('/login');
        $this->postJson('/media/youtube/'.$id.'/retirement', ['expectedVersion' => 1])->assertUnauthorized();
        $this->assertDatabaseHas('youtube_links', ['state' => 'saved', 'version' => 1]);
        try {
            app(PrivateYoutube::class)->retire($owner, $this->contextFor($owner), $id, 1);
            $this->fail('Stale internal session authority accepted.');
        } catch (HttpException $exception) {
            $this->assertSame(403, $exception->getStatusCode());
        }
    }

    public function test_actual_selection_retains_links_and_unselection_allows_idempotent_retirement(): void
    {
        $owner = User::factory()->create();
        $this->signedIn($owner);
        $id = $this->saveLink();
        $path = $this->draft($owner);
        $this->get($path.'/youtube/'.$id)->assertNotFound();
        $this->patch($path, ['expectedVersion' => 1, 'entries' => [], 'selectedYoutubeIds' => [$id]])->assertRedirect();
        $this->get($path)->assertInertia(fn (Assert $page) => $page->where('draft.selectedYoutubeIds', [$id])->etc());
        $this->get($path.'/youtube/'.$id)->assertOk();
        $this->postJson('/media/youtube/'.$id.'/retirement', ['expectedVersion' => 1])->assertConflict();
        $this->patchJson($path, ['expectedVersion' => 1, 'entries' => [], 'selectedYoutubeIds' => []])->assertConflict();
        $this->patch($path, ['expectedVersion' => 2, 'entries' => []])->assertRedirect();
        $this->assertDatabaseCount('resume_youtube_links', 1);
        $this->patch($path, ['expectedVersion' => 3, 'entries' => [], 'selectedYoutubeIds' => []])->assertRedirect();
        $this->postJson('/media/youtube/'.$id.'/retirement', ['expectedVersion' => 2])->assertConflict();
        $this->postJson('/media/youtube/'.$id.'/retirement', ['expectedVersion' => 1])->assertOk()->assertJsonPath('link.state', 'retired');
        $this->postJson('/media/youtube/'.$id.'/retirement', ['expectedVersion' => 1])->assertOk();
        $this->get('/media/youtube/'.$id)->assertNotFound();
        $this->patchJson($path, ['expectedVersion' => 4, 'entries' => [], 'selectedYoutubeIds' => [$id]])->assertUnprocessable();
        $this->assertDatabaseHas('resume_drafts', ['version' => 4]);
        $this->assertDatabaseCount('storage_reservations', 0);
    }

    public function test_foreign_or_wrong_language_selection_cannot_partially_save_the_draft(): void
    {
        $owner = User::factory()->create();
        $this->signedIn($owner);
        $id = $this->saveLink('de');
        $path = $this->draft($owner);
        $this->patchJson($path, ['expectedVersion' => 1, 'entries' => [], 'selectedYoutubeIds' => [$id]])->assertUnprocessable();
        $other = User::factory()->create();
        $this->signedIn($other);
        $otherPath = $this->draft($other);
        $this->patchJson($otherPath, ['expectedVersion' => 1, 'entries' => [], 'selectedYoutubeIds' => [$id]])->assertUnprocessable();
        $this->get($path.'/youtube/'.$id)->assertNotFound();
        $this->assertDatabaseCount('resume_youtube_links', 0);
        $this->assertDatabaseMissing('resume_drafts', ['version' => 2]);
    }

    public function test_selection_limit_and_duplicate_ids_are_enforced(): void
    {
        $owner = User::factory()->create();
        $this->signedIn($owner);
        $id = $this->saveLink(null);
        $path = $this->draft($owner);
        $this->patchJson($path, ['expectedVersion' => 1, 'entries' => [], 'selectedYoutubeIds' => [$id, $id]])->assertUnprocessable();
        $ids = [];
        for ($index = 0; $index < 21; $index++) {
            $link = new YoutubeLink;
            $link->forceFill(['id' => Uuid::uuid7()->getBytes(), 'owner_id' => $owner->id, 'video_id' => str_pad((string) $index, 11, '0', STR_PAD_LEFT), 'name' => 'Synthetic '.$index, 'locale' => null, 'state' => 'saved', 'version' => 1])->save();
            $ids[] = (string) Uuid::fromBytes($link->id);
        }
        $this->patchJson($path, ['expectedVersion' => 1, 'entries' => [], 'selectedYoutubeIds' => $ids])->assertUnprocessable();
        $this->patch($path, ['expectedVersion' => 1, 'entries' => [], 'selectedYoutubeIds' => array_slice($ids, 0, 20)])->assertRedirect();
        $this->assertDatabaseCount('resume_youtube_links', 20);
        $ticket = $this->postJson('/account/storage-reservations', ['operationId' => (string) Uuid::uuid7(), 'category' => 'text', 'bytes' => 4])->assertOk()->json('reservation');
        $received = $this->call('PUT', '/account/storage-reservations/'.$ticket['id'].'/content', [], [], [], ['CONTENT_TYPE' => 'application/octet-stream', 'HTTP_ACCEPT' => 'application/json', 'CONTENT_LENGTH' => '4'], 'test')->assertOk()->json('reservation');
        $file = $this->postJson('/media/text', ['reservationId' => $ticket['id'], 'expectedVersion' => $received['version'], 'name' => 'fixture.txt', 'locale' => null])->assertCreated()->json('artifact.id');
        $this->patchJson($path, ['expectedVersion' => 2, 'entries' => [], 'selectedArtifactIds' => [$file]])->assertUnprocessable();
        $this->assertDatabaseCount('resume_youtube_links', 20);
        $this->assertDatabaseCount('resume_artifacts', 0);
        $this->assertDatabaseHas('resume_drafts', ['version' => 2]);
    }

    public function test_neutral_links_can_be_selected_independently_in_each_language(): void
    {
        $owner = User::factory()->create();
        $this->signedIn($owner);
        $id = $this->saveLink(null);
        $path = $this->draft($owner);
        $resume = substr($path, strlen('/resumes/'), 36);
        $profile = Profile::query()->where('owner_id', $owner->id)->sole();
        app(ResumeDrafts::class)->create($owner, '', 'de', (int) $profile->version, [], $this->contextFor($owner), $resume);
        $this->patch($path, ['expectedVersion' => 1, 'entries' => [], 'selectedYoutubeIds' => [$id]])->assertRedirect();
        $this->get('/resumes/'.$resume.'/drafts/de')->assertInertia(fn (Assert $page) => $page->where('draft.selectedYoutubeIds', [])->etc());
        $this->patch('/resumes/'.$resume.'/drafts/de', ['expectedVersion' => 1, 'entries' => [], 'selectedYoutubeIds' => [$id]])->assertRedirect();
        $this->patch($path, ['expectedVersion' => 2, 'entries' => [], 'selectedYoutubeIds' => []])->assertRedirect();
        $this->postJson('/media/youtube/'.$id.'/retirement', ['expectedVersion' => 1])->assertConflict();
        $this->get('/resumes/'.$resume.'/drafts/de/youtube/'.$id)->assertOk();
    }

    public function test_library_identity_limit_and_name_shape_are_bounded(): void
    {
        $owner = User::factory()->create();
        $this->signedIn($owner);
        $this->postJson('/media/youtube', ['url' => 'https://youtu.be/M7lc1UVf-VE', 'name' => "bad\nname", 'locale' => null])->assertUnprocessable();
        for ($index = 0; $index < 99; $index++) {
            $link = new YoutubeLink;
            $link->forceFill(['id' => Uuid::uuid7()->getBytes(), 'owner_id' => $owner->id, 'video_id' => str_pad((string) $index, 11, '0', STR_PAD_LEFT), 'name' => 'Synthetic '.$index, 'locale' => null, 'state' => 'saved', 'version' => 1])->save();
        }
        $this->saveLink(null);
        $this->postJson('/media/youtube', ['url' => 'https://youtu.be/AAAAAAAAAAA', 'name' => 'Beyond allowance', 'locale' => null])->assertUnprocessable();
        $this->assertDatabaseCount('youtube_links', 100);
    }
}
