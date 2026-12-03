<?php

namespace Tests\Feature;

use App\Models\Profile;
use App\Models\User;
use App\Models\YoutubeLink;
use App\Services\PrivateYoutube;
use App\Services\ResumeDrafts;
use Illuminate\Support\Facades\DB;
use Symfony\Component\Process\InputStream;
use Symfony\Component\Process\Process;
use Tests\Concerns\AuthenticatesAccounts;
use Tests\TestCase;

class YoutubeSelectionConcurrencyTest extends TestCase
{
    use AuthenticatesAccounts;

    public function test_real_selection_racing_removal_never_selects_a_retired_link(): void
    {
        $this->assertSame('resumefolio_core_test', DB::selectOne('SELECT DATABASE() AS name')->name);
        $owner = User::factory()->create();
        $context = $this->contextFor($owner);
        $processes = [];
        $streams = [];
        try {
            $id = app(PrivateYoutube::class)->save($owner, $context, 'https://youtu.be/M7lc1UVf-VE', 'Concurrent synthetic link', null)['link']['id'];
            $profile = Profile::query()->where('owner_id', $owner->id)->sole();
            $resume = app(ResumeDrafts::class)->create($owner, 'Concurrent link selection', 'en', (int) $profile->version, [], $context);
            foreach (['youtube-select', 'youtube-retire'] as $action) {
                $stream = new InputStream;
                $process = new Process([PHP_BINARY, base_path('tests/Support/artifact-lifecycle-worker.php')], base_path(), null, $stream, 20);
                $process->start();
                $stream->write(json_encode(['action' => $action, 'user' => $owner->getAuthIdentifier(), 'resume' => $resume, 'link' => $id,
                    'context' => [(int) $owner->session_generation, hash('sha256', $owner->password_hash), '', now()->timestamp, now()->timestamp, now()->timestamp]], JSON_THROW_ON_ERROR)."\n");
                $processes[] = $process;
                $streams[] = $stream;
                $this->assertTrue($process->waitUntil(fn ($type, $output) => str_contains($output, 'ready')), $process->getErrorOutput());
            }
            foreach ($streams as $stream) {
                $stream->write("go\n");
                $stream->close();
            }
            foreach ($processes as $process) {
                $this->assertSame(0, $process->wait(), $process->getErrorOutput());
            }
            $link = YoutubeLink::query()->where('owner_id', $owner->id)->sole();
            if ($link->state === 'saved') {
                $this->assertStringContainsString('selected', $processes[0]->getOutput());
                $this->assertStringContainsString('denied:409', $processes[1]->getOutput());
                $this->assertSame(1, DB::table('resume_youtube_links')->where('owner_id', $owner->id)->count());
            } else {
                $this->assertSame('retired', $link->state);
                $this->assertStringContainsString('denied:422', $processes[0]->getOutput());
                $this->assertStringContainsString('retired', $processes[1]->getOutput());
                $this->assertSame(0, DB::table('resume_youtube_links')->where('owner_id', $owner->id)->count());
            }
        } finally {
            foreach ($processes as $process) {
                $process->stop();
            }
            foreach ($streams as $stream) {
                $stream->close();
            }
            DB::table('resume_youtube_links')->where('owner_id', $owner->id)->delete();
            DB::table('youtube_links')->where('owner_id', $owner->id)->delete();
            DB::table('resume_drafts')->where('owner_id', $owner->id)->delete();
            DB::table('resumes')->where('owner_id', $owner->id)->delete();
            DB::table('audit_events')->where('actor_id', $owner->id)->delete();
            DB::table('profiles')->where('owner_id', $owner->id)->delete();
            DB::table('users')->where('id', $owner->id)->delete();
        }
    }
}
