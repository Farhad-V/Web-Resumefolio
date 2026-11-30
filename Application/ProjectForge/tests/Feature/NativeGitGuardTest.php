<?php

namespace Tests\Feature;

use Tests\TestCase;

class NativeGitGuardTest extends TestCase
{
    public function test_native_git_is_closed_for_discovery_pack_and_dumb_requests(): void
    {
        foreach (['/git/example.git/info/refs?service=git-receive-pack', '/example.git/HEAD', '/git/example.git/git-upload-pack', '/example.git'] as $path) {
            $this->get($path)->assertStatus(503);
            $this->post($path, [], ['REMOTE_USER' => 'forged'])->assertStatus(503);
        }
    }

    public function test_incoming_git_ceiling_is_applied_before_any_body_or_process_admission(): void
    {
        $path = '/git/example.git/git-receive-pack';
        $this->call('POST', $path, [], [], [], ['CONTENT_LENGTH' => '67108865'], '')->assertStatus(413);
        $this->call('POST', $path, [], [], [], ['CONTENT_LENGTH' => '67108864'], '')->assertStatus(503);
        $this->call('POST', $path, [], [], [], ['CONTENT_LENGTH' => '0'], 'untrusted')->assertStatus(503);
    }
}
