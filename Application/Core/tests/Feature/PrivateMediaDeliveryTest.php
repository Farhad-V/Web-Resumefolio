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
use Tests\TestCase;

class PrivateMediaDeliveryTest extends TestCase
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

    private function file(string $body = '0123456789', ?string $locale = null): string
    {
        $ticket = $this->postJson('/account/storage-reservations', ['operationId' => (string) Uuid::uuid7(), 'category' => 'text', 'bytes' => strlen($body)])->assertOk()->json('reservation');
        $ticket = $this->call('PUT', '/account/storage-reservations/'.$ticket['id'].'/content', [], [], [], ['CONTENT_TYPE' => 'application/octet-stream', 'HTTP_ACCEPT' => 'application/json', 'CONTENT_LENGTH' => (string) strlen($body)], $body)->assertOk()->json('reservation');

        return $this->postJson('/media/text', ['reservationId' => $ticket['id'], 'expectedVersion' => $ticket['version'], 'name' => 'Private Notizen.md', 'locale' => $locale])->assertCreated()->json('artifact.id');
    }

    private function resume(User $owner): string
    {
        $profile = Profile::query()->where('owner_id', $owner->id)->sole();
        $this->post('/resumes', ['title' => 'Private selection fixture', 'locale' => 'en', 'expectedSourceVersion' => (int) $profile->version, 'selectedEntryIds' => []])->assertRedirect();

        return (string) Uuid::fromBytes(Resume::query()->where('owner_id', $owner->id)->orderByDesc('id')->firstOrFail()->id);
    }

    private function select(string $resume, int $version, array $ids, string $locale = 'en')
    {
        return $this->patchJson('/resumes/'.$resume.'/drafts/'.$locale, ['expectedVersion' => $version, 'entries' => [], 'selectedArtifactIds' => $ids]);
    }

    public function test_owner_can_read_download_head_and_inspect_only_safe_metadata(): void
    {
        $this->signedIn(User::factory()->create());
        $id = $this->file();
        $this->get('/media/'.$id)->assertOk()->assertJsonPath('artifact.name', 'Private Notizen.md')->assertJsonMissingPath('artifact.storage_key')->assertJsonMissingPath('artifact.sha256');
        $this->get('/media/'.$id.'/content')->assertOk()->assertContent('0123456789')->assertHeader('Content-Type', 'text/plain; charset=UTF-8')->assertHeader('Cache-Control', 'no-store, private')->assertHeader('X-Content-Type-Options', 'nosniff')->assertHeader('Content-Security-Policy', "default-src 'none'; sandbox")->assertHeader('Accept-Ranges', 'bytes');
        $this->get('/media/'.$id.'/content?download=1')->assertOk()->assertContent('0123456789')->assertHeader('Content-Disposition', 'attachment; filename="Private Notizen.md"');
        $this->head('/media/'.$id.'/content', ['Range' => 'bytes=2-4'])->assertOk()->assertContent('')->assertHeader('Content-Length', '10')->assertHeaderMissing('Content-Range');
        $this->get('/storage/'.$id)->assertNotFound();
        $this->get('/media/../../etc/passwd/content')->assertNotFound();
    }

    public function test_byte_ranges_suffix_open_ended_and_if_range_obey_the_same_private_boundary(): void
    {
        $this->signedIn(User::factory()->create());
        $id = $this->file();
        $path = '/media/'.$id.'/content';
        foreach (['bytes=2-4' => '234', 'bytes=8-' => '89', 'bytes=-3' => '789', 'bytes=8-99999999999999999999999' => '89', 'bytes=-9999999999999999999999' => '0123456789'] as $range => $body) {
            $this->get($path, ['Range' => $range])->assertStatus(206)->assertContent($body)->assertHeader('Content-Length', (string) strlen($body));
        }
        $this->get($path, ['Range' => 'bytes=2-4'])->assertHeader('Content-Range', 'bytes 2-4/10');
        foreach (['bytes=10-', 'bytes=-0', 'bytes=999999999999999999999999-'] as $range) {
            $this->get($path, ['Range' => $range])->assertStatus(416)->assertContent('')->assertHeader('Content-Range', 'bytes */10');
        }
        foreach (['items=1-2', 'bytes=bad', 'bytes=4-2', 'bytes=1-2,4-5'] as $range) {
            $this->get($path, ['Range' => $range])->assertOk()->assertContent('0123456789');
        }
        $etag = '"'.hash('sha256', '0123456789').'"';
        $this->get($path, ['Range' => 'bytes=2-4', 'If-Range' => $etag])->assertStatus(206)->assertContent('234');
        $this->get($path, ['Range' => 'bytes=2-4', 'If-Range' => '"old"'])->assertOk()->assertContent('0123456789');
    }

    public function test_foreign_administrator_guest_and_revoked_sessions_cannot_read_private_bytes_or_metadata(): void
    {
        $owner = User::factory()->create();
        $this->signedIn($owner);
        $id = $this->file('secret fixture');
        foreach ([User::factory()->create(), User::factory()->administrator()->create()] as $other) {
            $this->signedIn($other, $other->is_admin);
            $this->getJson('/media/'.$id)->assertNotFound();
            $this->getJson('/media/'.$id.'/content', ['Range' => 'bytes=0-2'])->assertNotFound()->assertDontSee('secret fixture');
            $this->head('/media/'.$id.'/content')->assertNotFound();
        }
        $this->signedIn($owner);
        DB::table('users')->where('id', $owner->id)->update(['session_generation' => 2]);
        $this->getJson('/media/'.$id.'/content', ['Range' => 'bytes=0-2'])->assertRedirect('/login')->assertDontSee('secret fixture');
        auth()->logout();
        $this->getJson('/media/'.$id)->assertUnauthorized();
    }

    public function test_unusable_missing_or_changed_payloads_never_serve_content(): void
    {
        $this->signedIn(User::factory()->create());
        $id = $this->file();
        $artifact = Artifact::query()->sole();
        foreach (['quarantined', 'failed', 'retired', 'deleting', 'deleted'] as $state) {
            $artifact->forceFill(['state' => $state])->save();
            $this->getJson('/media/'.$id.'/content')->assertNotFound();
        }
        $artifact->forceFill(['state' => 'usable'])->save();
        Storage::disk('local')->put($artifact->storage_key, 'xxxxxxxxxx');
        $this->getJson('/media/'.$id.'/content', ['Range' => 'bytes=0-2'])->assertConflict()->assertDontSee('xxx');
        Storage::disk('local')->delete($artifact->storage_key);
        $this->getJson('/media/'.$id.'/content')->assertConflict();
    }

    public function test_selections_are_ordered_per_resume_and_language_preserved_on_text_save_and_never_publish(): void
    {
        $owner = User::factory()->create();
        $this->signedIn($owner);
        $one = $this->file('first');
        $two = $this->file('second');
        $first = $this->resume($owner);
        $second = $this->resume($owner);
        $this->post('/resumes/'.$first.'/drafts', ['locale' => 'de', 'expectedSourceVersion' => 1, 'selectedEntryIds' => []])->assertRedirect();
        $this->select($first, 1, [$two, $one])->assertRedirect();
        $this->get('/resumes/'.$first.'/drafts/en')->assertInertia(fn (Assert $p) => $p->where('draft.selectedArtifactIds', [$two, $one])->where('draft.version', 2));
        foreach ([[$second, 'en'], [$first, 'de']] as [$resume, $locale]) {
            $this->get('/resumes/'.$resume.'/drafts/'.$locale)->assertInertia(fn (Assert $p) => $p->where('draft.selectedArtifactIds', []));
            $this->getJson('/resumes/'.$resume.'/drafts/'.$locale.'/media/'.$one.'/content')->assertNotFound();
        }
        $this->get('/resumes/'.$first.'/drafts/en/media/'.$one.'/content')->assertOk()->assertContent('first');
        $this->patch('/resumes/'.$first.'/drafts/en', ['expectedVersion' => 2, 'entries' => []])->assertRedirect();
        $this->assertDatabaseCount('resume_artifacts', 2);
        $this->assertSame(2, DB::table('storage_references')->where('consumer_type', 'draft')->count());
        $this->select($first, 3, [])->assertRedirect();
        $this->getJson('/resumes/'.$first.'/drafts/en/media/'.$one.'/content')->assertNotFound();
        $this->get('/media/'.$one.'/content')->assertOk()->assertContent('first');
        $this->assertDatabaseCount('resume_artifacts', 0);
        $this->assertSame(0, DB::table('storage_references')->where('consumer_type', 'draft')->count());
        $this->assertSame(2, DB::table('storage_references')->where('consumer_type', 'artifact')->count());
        $this->assertDatabaseMissing('audit_events', ['event_type' => 'resume.published']);
    }

    public function test_invalid_cross_owner_language_failed_and_stale_selection_preserve_previous_associations(): void
    {
        $owner = User::factory()->create();
        $this->signedIn($owner);
        $valid = $this->file();
        $german = $this->file('deutsch', 'de');
        $broken = $this->file('unavailable');
        Artifact::query()->whereKey(Uuid::fromString($broken)->getBytes())->update(['state' => 'failed']);
        $resume = $this->resume($owner);
        $this->select($resume, 1, [$valid])->assertRedirect();
        $other = User::factory()->create();
        $this->signedIn($other);
        $foreign = $this->file('foreign');
        $this->select($resume, 2, [$foreign])->assertNotFound();
        $this->signedIn($owner);
        foreach ([[$german], [$broken], [$foreign], [$valid, $valid]] as $ids) {
            $this->select($resume, 2, $ids)->assertUnprocessable();
        }
        $this->select($resume, 1, [])->assertConflict();
        $this->get('/resumes/'.$resume.'/drafts/en')->assertInertia(fn (Assert $p) => $p->where('draft.selectedArtifactIds', [$valid])->where('draft.version', 2));
        DB::table('users')->where('id', $owner->id)->update(['session_generation' => 2]);
        $this->select($resume, 2, [])->assertRedirect('/login');
        $this->assertDatabaseCount('resume_artifacts', 1);
    }

    public function test_missing_selected_payload_rolls_back_text_version_and_reference_replacement(): void
    {
        $owner = User::factory()->create();
        $this->signedIn($owner);
        $valid = $this->file('keep this');
        $missing = $this->file('missing file');
        $german = $this->file('German only', 'de');
        $resume = $this->resume($owner);
        $this->select($resume, 1, [$valid])->assertRedirect();
        $artifact = Artifact::query()->whereKey(Uuid::fromString($missing)->getBytes())->sole();
        Storage::disk('local')->delete($artifact->storage_key);
        $this->patchJson('/resumes/'.$resume.'/drafts/en', ['expectedVersion' => 2,
            'entries' => [['id' => (string) Uuid::uuid7(), 'text' => 'Must not be committed']], 'selectedArtifactIds' => [$missing]])->assertConflict();
        $this->get('/resumes/'.$resume.'/drafts/en')->assertInertia(fn (Assert $p) => $p->where('draft.version', 2)->where('draft.entries', [])->where('draft.selectedArtifactIds', [$valid])
            ->where('media.items', fn ($items) => ! in_array($german, array_column($items->toArray(), 'id'), true)));
        $this->assertDatabaseCount('resume_artifacts', 1);
        $this->assertSame(1, DB::table('storage_references')->where('consumer_type', 'draft')->count());
        $this->patchJson('/resumes/'.$resume.'/drafts/en', ['expectedVersion' => 2, 'entries' => [], 'selectedArtifactIds' => array_fill(0, 21, $valid)])->assertUnprocessable();
    }

    public function test_archived_or_deleted_resume_and_deleted_draft_deny_selected_direct_paths(): void
    {
        $owner = User::factory()->create();
        $this->signedIn($owner);
        $id = $this->file();
        $resume = $this->resume($owner);
        $this->select($resume, 1, [$id])->assertRedirect();
        $path = '/resumes/'.$resume.'/drafts/en/media/'.$id.'/content';
        foreach (['archived_at', 'deleted_at'] as $column) {
            DB::table('resumes')->where('id', Uuid::fromString($resume)->getBytes())->update([$column => now()]);
            $this->getJson($path, ['Range' => 'bytes=0-2'])->assertNotFound();
            DB::table('resumes')->where('id', Uuid::fromString($resume)->getBytes())->update([$column => null]);
        }
        DB::table('resume_drafts')->where('resume_id', Uuid::fromString($resume)->getBytes())->update(['deleted_at' => now()]);
        $this->getJson($path)->assertNotFound();
        $this->get('/media/'.$id.'/content')->assertOk()->assertContent('0123456789');
    }
}
