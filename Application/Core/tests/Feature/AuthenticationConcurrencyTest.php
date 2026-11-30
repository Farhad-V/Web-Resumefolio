<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Password;
use Symfony\Component\Process\InputStream;
use Symfony\Component\Process\Process;
use Tests\TestCase;

class AuthenticationConcurrencyTest extends TestCase
{
    public function test_same_password_reset_token_cannot_be_consumed_by_competing_connections(): void
    {
        $this->assertSame('resumefolio_core_test', DB::selectOne('SELECT DATABASE() AS name')->name);
        $user = User::factory()->create();
        try {
            $token = Password::broker('users')->createToken($user);
            $this->race(array_map(fn ($password) => ['mode' => 'reset', 'data' => [
                'email' => $user->email_normalized, 'token' => $token, 'password' => $password, 'password_confirmation' => $password,
            ]], ['First concurrent recovery passphrase', 'Second concurrent recovery passphrase']));
            $this->assertSame(2, $user->fresh()->version);
            $this->assertTrue(Hash::check('First concurrent recovery passphrase', $user->fresh()->password_hash) || Hash::check('Second concurrent recovery passphrase', $user->fresh()->password_hash));
            $this->assertDatabaseMissing('password_reset_tokens', ['email' => $user->email_normalized]);
            $this->assertSame(1, DB::table('audit_events')->where('resource_id', $user->id)->where('event_type', 'account.password_reset')->count());
        } finally {
            $this->clean($user);
        }
    }

    public function test_same_totp_recovery_code_cannot_be_consumed_by_competing_connections(): void
    {
        $this->assertSame('resumefolio_core_test', DB::selectOne('SELECT DATABASE() AS name')->name);
        $user = User::factory()->administrator()->create();
        try {
            $payload = ['mode' => 'factor', 'userId' => $user->getAuthIdentifier(), 'data' => ['recovery_code' => 'synthetic-one-use-recovery-code']];
            $this->race([$payload, $payload]);
            $this->assertNotContains('synthetic-one-use-recovery-code', $user->fresh()->recoveryCodes());
            $this->assertSame(1, DB::table('audit_events')->where('resource_id', $user->id)->where('event_type', 'account.factor_verified')->count());
        } finally {
            $this->clean($user);
        }
    }

    private function race(array $inputs): void
    {
        $processes = [];
        $streams = [];
        try {
            foreach ($inputs as $input) {
                $stream = new InputStream;
                $process = new Process([PHP_BINARY, base_path('tests/Support/authentication-race.php')], base_path(), null, $stream, 20);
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
            $this->assertSame(['accepted', 'denied'], $outcomes);
        } finally {
            foreach ($processes as $process) {
                $process->stop();
            }
        }
    }

    private function clean(User $user): void
    {
        DB::table('password_reset_tokens')->where('email', $user->email_normalized)->delete();
        DB::table('audit_events')->where('resource_id', $user->id)->delete();
        DB::table('profiles')->where('owner_id', $user->id)->delete();
        DB::table('users')->where('id', $user->id)->delete();
    }
}
