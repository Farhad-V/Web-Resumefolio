<?php

namespace Tests\Feature;

use App\Auth\SessionAuthentication;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Symfony\Component\Process\InputStream;
use Symfony\Component\Process\Process;
use Tests\TestCase;

class AuthorityConcurrencyTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->assertSame('resumefolio_core_test', DB::selectOne('SELECT DATABASE() AS name')->name);
    }

    public function test_same_account_version_has_one_winner_for_concurrent_administrator_changes(): void
    {
        $actor = User::factory()->administrator()->create();
        $target = User::factory()->create();
        try {
            $input = $this->operation($actor, $target, true);
            $this->assertSame(['accepted', 'conflict'], $this->race([$input, [...$input, 'value' => false]]));
            $this->assertSame(2, $target->fresh()->version);
            $this->assertSame(2, $target->fresh()->session_generation);
            $this->assertSame(1, DB::table('audit_events')->where('resource_id', $target->id)->count());
        } finally {
            $this->clean([$actor, $target]);
        }
    }

    public function test_two_administrators_cannot_both_demote_each_other_from_stale_contexts(): void
    {
        $first = User::factory()->administrator()->create();
        $second = User::factory()->administrator()->create();
        try {
            $this->assertSame(['accepted', 'forbidden'], $this->race([$this->operation($first, $second, false), $this->operation($second, $first, false)]));
            $this->assertSame(1, User::query()->whereIn('id', [$first->id, $second->id])->where('is_admin', true)->count());
        } finally {
            $this->clean([$first, $second]);
        }
    }

    public function test_initial_bootstrap_is_single_use_across_real_competing_connections(): void
    {
        $this->assertSame(0, User::query()->where('is_admin', true)->count());
        $this->assertNull(DB::table('identity_control')->where('id', 1)->value('bootstrap_completed_at'));
        $emails = ['bootstrap-race-a@example.test', 'bootstrap-race-b@example.test'];
        try {
            $this->assertSame(['accepted', 'bootstrap_unavailable'], $this->race(array_map(fn ($email) => ['mode' => 'bootstrap', 'email' => $email], $emails)));
            $this->assertSame(1, User::query()->whereIn('email_normalized', $emails)->where('is_admin', true)->count());
            $this->assertSame(1, DB::table('audit_events')->where('event_type', 'account.administrator_bootstrapped')->count());
        } finally {
            $this->clean(User::query()->whereIn('email_normalized', $emails)->get()->all());
            DB::table('identity_control')->where('id', 1)->update(['bootstrap_completed_at' => null]);
        }
    }

    private function operation(User $actor, User $target, bool $value): array
    {
        return ['mode' => 'administrator', 'actorId' => $actor->getAuthIdentifier(), 'targetId' => $target->getAuthIdentifier(), 'value' => $value,
            'context' => [(int) $actor->session_generation, hash('sha256', $actor->password_hash), SessionAuthentication::factorFingerprint($actor), now()->timestamp, now()->timestamp, now()->timestamp]];
    }

    private function race(array $inputs): array
    {
        $processes = [];
        $streams = [];
        try {
            foreach ($inputs as $input) {
                $stream = new InputStream;
                $process = new Process([PHP_BINARY, base_path('tests/Support/authority-race.php')], base_path(), null, $stream, 20);
                $process->start();
                $stream->write(json_encode($input)."\n");
                $processes[] = $process;
                $streams[] = $stream;
            }
            foreach ($processes as $process) {
                $this->assertTrue($process->waitUntil(fn ($type, $output) => str_contains($output, 'ready')));
            }
            foreach ($streams as $stream) {
                $stream->write("go\n");
                $stream->close();
            }
            $outcomes = [];
            foreach ($processes as $process) {
                $this->assertSame(0, $process->wait(), $process->getErrorOutput());
                $outcomes[] = trim(str_replace('ready', '', $process->getOutput()));
            }
            sort($outcomes);

            return $outcomes;
        } finally {
            foreach ($processes as $process) {
                $process->stop();
            }
        }
    }

    private function clean(array $users): void
    {
        foreach ($users as $user) {
            DB::table('profiles')->where('owner_id', $user->id)->delete();
            DB::table('audit_events')->where('resource_id', $user->id)->delete();
            DB::table('users')->where('id', $user->id)->delete();
        }
    }
}
