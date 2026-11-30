<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Ramsey\Uuid\Uuid;
use Symfony\Component\Process\InputStream;
use Symfony\Component\Process\Process;
use Tests\TestCase;

class InvitationConcurrencyTest extends TestCase
{
    public function test_competing_real_database_connections_can_activate_only_once(): void
    {
        $this->assertSame('resumefolio_core_test', DB::selectOne('SELECT DATABASE() AS name')->name);
        $userId = Uuid::uuid7()->getBytes();
        $invitationId = Uuid::uuid7()->getBytes();
        $token = bin2hex(random_bytes(32));
        $processes = [];
        try {
            DB::table('users')->insert(['id' => $userId, 'email_normalized' => Uuid::uuid7().'@example.test', 'created_at' => now(), 'updated_at' => now()]);
            DB::table('invitations')->insert(['id' => $invitationId, 'user_id' => $userId, 'token_hash' => hash('sha256', $token, true), 'created_at' => now(), 'expires_at' => now()->addHours(72)]);
            $streams = [];
            foreach (['First unique synthetic passphrase', 'Second unique synthetic passphrase'] as $password) {
                $stream = new InputStream;
                $process = new Process([PHP_BINARY, base_path('tests/Support/activate.php')], base_path(), null, $stream, 20);
                $process->start();
                $stream->write(json_encode(['token' => $token, 'password' => $password])."\n");
                $streams[] = $stream;
                $processes[] = $process;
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
            $this->assertSame(['activated', 'denied'], $outcomes);
            $user = DB::table('users')->where('id', $userId)->first();
            $this->assertSame('active', $user->state);
            $this->assertSame(2, $user->version);
            $this->assertNotNull(DB::table('invitations')->where('id', $invitationId)->value('consumed_at'));
            $this->assertTrue(Hash::check('First unique synthetic passphrase', $user->password_hash) || Hash::check('Second unique synthetic passphrase', $user->password_hash));
        } finally {
            foreach ($processes as $process) {
                $process->stop();
            }
            DB::table('invitations')->where('id', $invitationId)->delete();
            DB::table('audit_events')->where('resource_id', $userId)->delete();
            DB::table('profiles')->where('owner_id', $userId)->delete();
            DB::table('users')->where('id', $userId)->delete();
        }
    }
}
