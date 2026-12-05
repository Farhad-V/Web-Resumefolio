<?php

namespace Tests\Feature;

use App\Models\PublicationRevision;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Ramsey\Uuid\Uuid;
use Tests\Concerns\AuthenticatesAccounts;
use Tests\Concerns\CreatesRecoveryPublication;
use Tests\TestCase;

class SharedPublicationYoutubeTest extends TestCase
{
    use AuthenticatesAccounts, CreatesRecoveryPublication, DatabaseTransactions;

    private function fixture(bool $youtube = true, bool $files = false, string $name = 'Selected synthetic video'): array
    {
        $this->withoutMiddleware(ThrottleRequests::class);
        $f = $this->recoveryPublication();
        $selected = $this->postJson('/media/youtube', ['url' => 'https://youtu.be/M7lc1UVf-VE', 'name' => $name, 'locale' => 'en'])->assertCreated()->json('link.id');
        $unselected = $this->postJson('/media/youtube', ['url' => 'https://youtu.be/aqz-KE-bpKQ', 'name' => 'Private unselected video', 'locale' => 'en'])->assertCreated()->json('link.id');
        $draft = '/resumes/'.$f['resume'].'/drafts/en';
        $this->patch($draft, ['expectedVersion' => 2, 'entries' => [['id' => (string) Uuid::uuid7(), 'text' => 'Selected video context']], 'selectedArtifactIds' => [], 'selectedYoutubeIds' => [$selected]])->assertRedirect();
        $review = $this->getJson($draft.'/publication')->assertOk()->json('candidate.reviewToken');
        $publication = $this->postJson($draft.'/publications', ['operationId' => (string) Uuid::uuid7(), 'reviewToken' => $review, 'confirmed' => true, 'displayName' => 'Synthetic video owner', 'contactMethod' => 'video@fixture.invalid'])->assertCreated()->json('publication.id');
        $path = '/resumes/'.$f['resume'].'/publications/'.$publication;
        $command = ['operationId' => (string) Uuid::uuid7(), 'password' => 'Synthetic video sharing phrase!', 'password_confirmation' => 'Synthetic video sharing phrase!', 'includeFiles' => $files, 'includeYoutube' => $youtube];
        $share = $this->postJson($path.'/shares', $command)->assertCreated()->json('share');

        return [...$f, 'path' => $path, 'publication' => $publication, 'draft' => $draft, 'selected' => $selected, 'unselected' => $unselected, 'share' => $share, 'command' => $command];
    }

    private function viewer(array $f): void
    {
        Auth::forgetGuards();
        $this->flushSession();
        $this->postJson('/shared/access', ['shareToken' => parse_url($f['share']['url'], PHP_URL_FRAGMENT), 'password' => 'Synthetic video sharing phrase!'])->assertOk();
    }

    public function test_opted_in_viewer_receives_only_selected_local_player_and_watch_routes(): void
    {
        $f = $this->fixture();
        $this->viewer($f);
        $page = $this->getJson('/shared/view')->assertOk()->assertJsonCount(1, 'content.youtube')->assertJsonPath('content.youtube.0.name', 'Selected synthetic video')
            ->assertJsonPath('content.youtube.0.playerUrl', '/shared/youtube/'.$f['selected'].'/player')->assertJsonMissingPath('content.files');
        $page->assertDontSee('youtube-nocookie.com')->assertDontSee('aqz-KE-bpKQ')->assertDontSee($f['unselected']);
        $this->get('/shared/youtube/'.$f['selected'].'/player')->assertOk()->assertSee('https://www.youtube-nocookie.com/embed/M7lc1UVf-VE?autoplay=0&amp;rel=0', false)->assertHeader('Cache-Control', 'no-store, private');
        $this->get('/shared/youtube/'.$f['selected'].'/watch')->assertRedirect('https://www.youtube.com/watch?v=M7lc1UVf-VE')->assertHeader('Referrer-Policy', 'no-referrer');
        $this->get('/shared/youtube/'.$f['unselected'].'/player')->assertNotFound();
        $this->assertGuest();
    }

    public function test_existing_text_and_file_scopes_remain_compatible_and_cannot_gain_youtube_by_replay(): void
    {
        foreach ([false, true] as $files) {
            $f = $this->fixture(false, $files);
            $legacy = $f['command'];
            unset($legacy['includeYoutube']);
            $this->postJson($f['path'].'/shares', $legacy)->assertOk()->assertJsonPath('share.url', $f['share']['url'])->assertJsonPath('share.includeYoutube', false);
            $this->postJson($f['path'].'/shares', [...$legacy, 'includeYoutube' => true])->assertConflict();
            $this->patchJson($f['path'].'/shares/'.$f['share']['id'], ['action' => 'disable', 'expectedGeneration' => 1, 'includeYoutube' => true])->assertUnprocessable();
            $this->viewer($f);
            $this->getJson('/shared/view')->assertOk()->assertJsonMissingPath('content.youtube');
            foreach (['player', 'watch'] as $kind) {
                $this->get('/shared/youtube/'.$f['selected'].'/'.$kind)->assertNotFound()->assertHeaderMissing('Location');
            }
        }
    }

    public function test_opted_in_replay_is_one_effect_and_flags_cannot_collide(): void
    {
        $f = $this->fixture();
        $this->postJson($f['path'].'/shares', $f['command'])->assertOk()->assertJsonPath('share.id', $f['share']['id']);
        $this->postJson($f['path'].'/shares', [...$f['command'], 'includeYoutube' => false, 'includeFiles' => true])->assertConflict();
        $this->assertSame(1, DB::table('publication_shares')->where('owner_id', $f['owner']->id)->count());
        $audit = DB::table('audit_events')->where('actor_id', $f['owner']->id)->where('event_type', 'resume.share_created')->sole();
        $this->assertTrue(json_decode($audit->metadata_json, true)['youtube_enabled']);
    }

    public function test_no_proof_owner_login_other_share_and_unselected_ids_cannot_load_or_redirect(): void
    {
        $f = $this->fixture();
        $url = '/shared/youtube/'.$f['selected'];
        $this->get($url.'/player')->assertForbidden()->assertHeaderMissing('Location')->assertHeader('Cache-Control', 'no-store, private');
        $other = $this->fixture();
        $this->viewer($other);
        $this->get($url.'/player')->assertNotFound();
        $this->get($url.'/watch')->assertNotFound()->assertHeaderMissing('Location');
        $this->get('/shared/youtube/'.$other['unselected'].'/watch')->assertNotFound();
        $this->get('/shared/youtube/not-a-uuid/player')->assertNotFound();
        $this->get('/shared/youtube/'.$other['selected'].'/arbitrary')->assertNotFound();
        $this->get('/shared/youtube/'.$other['selected'].'/watch?url=https://attacker.invalid')->assertRedirect('https://www.youtube.com/watch?v=M7lc1UVf-VE');
    }

    public function test_password_and_disable_revoke_every_future_player_watch_head_range_or_conditional_request(): void
    {
        foreach (['password', 'disable'] as $action) {
            $f = $this->fixture();
            $this->viewer($f);
            $proof = session('viewer');
            $command = ['action' => $action, 'expectedGeneration' => 1];
            if ($action === 'password') {
                $command += ['password' => 'Changed synthetic video phrase!', 'password_confirmation' => 'Changed synthetic video phrase!'];
            }
            $this->signedIn($f['owner'])->patchJson($f['path'].'/shares/'.$f['share']['id'], $command)->assertOk();
            Auth::forgetGuards();
            $this->flushSession();
            foreach (['player', 'watch'] as $kind) {
                $url = '/shared/youtube/'.$f['selected'].'/'.$kind;
                $this->withSession(['viewer' => $proof])->get($url, ['Range' => 'bytes=0-8', 'If-None-Match' => '*'])->assertForbidden()->assertHeaderMissing('Location')->assertHeaderMissing('ETag')->assertHeader('Cache-Control', 'no-store, private')->assertDontSee('youtube-nocookie.com');
                $this->withSession(['viewer' => $proof])->head($url)->assertForbidden()->assertHeaderMissing('Location');
            }
        }
    }

    public function test_current_lifecycle_and_expiry_apply_to_player_and_watch(): void
    {
        $f = $this->fixture();
        $this->viewer($f);
        $proof = session('viewer');
        $url = '/shared/youtube/'.$f['selected'];
        DB::table('users')->where('id', $f['owner']->id)->update(['state' => 'suspended']);
        $this->withSession(['viewer' => $proof])->get($url.'/player')->assertForbidden();
        DB::table('users')->where('id', $f['owner']->id)->update(['state' => 'active']);
        DB::table('resumes')->where('owner_id', $f['owner']->id)->update(['archived_at' => now()]);
        $this->withSession(['viewer' => $proof])->get($url.'/watch')->assertForbidden();
        DB::table('resumes')->where('owner_id', $f['owner']->id)->update(['archived_at' => null]);
        foreach (['lastSeenAt' => 1800, 'startedAt' => 28800] as $field => $seconds) {
            foreach (['player', 'watch'] as $kind) {
                $this->withSession(['viewer' => [...$proof, $field => now()->timestamp - $seconds]])->get($url.'/'.$kind)->assertForbidden();
            }
        }
        $this->signedIn($f['owner'])->postJson($f['path'].'/withdrawal', ['operationId' => (string) Uuid::uuid7(), 'expectedLiveVersion' => 2, 'confirmed' => true])->assertOk();
        $this->withSession(['viewer' => $proof])->get($url.'/player')->assertForbidden();
        $this->withSession(['viewer' => $proof])->get($url.'/watch')->assertForbidden();
    }

    public function test_exact_retained_selection_survives_draft_edit_and_new_share_resets_load_consent_key(): void
    {
        $f = $this->fixture();
        $this->patch($f['draft'], ['expectedVersion' => 3, 'entries' => [['id' => (string) Uuid::uuid7(), 'text' => 'Later private draft']], 'selectedYoutubeIds' => []])->assertRedirect();
        $second = $this->postJson($f['path'].'/shares', [...$f['command'], 'operationId' => (string) Uuid::uuid7()])->assertCreated()->json('share');
        $this->viewer($f);
        $first = $this->getJson('/shared/view')->assertOk()->assertJsonPath('content.youtube.0.state', 'available')->json('content.youtube.0');
        $this->get('/shared/youtube/'.$f['selected'].'/watch')->assertRedirect('https://www.youtube.com/watch?v=M7lc1UVf-VE');
        $this->viewer([...$f, 'share' => $second]);
        $next = $this->getJson('/shared/view')->assertOk()->json('content.youtube.0');
        $this->assertSame($first['playerUrl'], $next['playerUrl']);
        $this->assertNotSame($first['key'], $next['key']);
        $this->assertStringNotContainsString($f['share']['id'], $first['key']);
    }

    public function test_tampered_snapshot_language_identity_or_missing_association_stays_unavailable(): void
    {
        $f = $this->fixture();
        $publication = PublicationRevision::query()->findOrFail(Uuid::fromString($f['publication'])->getBytes());
        $original = $publication->snapshot_json;
        $changed = $original;
        $changed['youtube'][0]['url'] = 'https://attacker.invalid/embed';
        $publication->forceFill(['snapshot_json' => $changed])->save();
        $this->viewer($f);
        $this->getJson('/shared/view')->assertOk()->assertJsonPath('content.youtube.0.state', 'unavailable')->assertJsonPath('content.youtube.0.playerUrl', null);
        $this->get('/shared/youtube/'.$f['selected'].'/watch')->assertNotFound()->assertHeaderMissing('Location');
        $publication->forceFill(['snapshot_json' => $original])->save();
        DB::table('youtube_links')->where('id', Uuid::fromString($f['selected'])->getBytes())->update(['locale' => 'de']);
        $this->get('/shared/youtube/'.$f['selected'].'/player')->assertNotFound();
        DB::table('youtube_links')->where('id', Uuid::fromString($f['selected'])->getBytes())->update(['locale' => 'en']);
        DB::table('publication_youtube_links')->where('publication_id', $publication->id)->delete();
        $this->get('/shared/youtube/'.$f['selected'].'/player')->assertNotFound();
    }

    public function test_player_shell_is_escaped_sandboxed_allowlisted_and_has_no_server_provider_fetch(): void
    {
        Http::preventStrayRequests();
        $f = $this->fixture(name: '<img src=x onerror=alert(1)>');
        $this->viewer($f);
        $page = $this->get('/shared/view')->assertOk()->assertDontSee('<iframe', false)->assertDontSee('youtube-nocookie.com');
        $response = $this->get('/shared/youtube/'.$f['selected'].'/player')->assertOk()->assertSee('&lt;img src=x onerror=alert(1)&gt;', false)->assertDontSee('<img src=x', false)
            ->assertSee('sandbox="allow-scripts allow-same-origin allow-presentation"', false)->assertSee('referrerpolicy="strict-origin"', false)->assertDontSee('enablejsapi');
        $this->assertStringContainsString('frame-src https://www.youtube-nocookie.com;', $response->headers->get('Content-Security-Policy'));
        Http::assertNothingSent();
    }
}
