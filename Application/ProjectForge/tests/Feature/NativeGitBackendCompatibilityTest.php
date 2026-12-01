<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\File;
use Symfony\Component\Process\Process;
use Tests\TestCase;

/** Local CGI capability evidence only: no HTTP listener or product Git admission. */
class NativeGitBackendCompatibilityTest extends TestCase
{
    private string $root;

    protected function setUp(): void
    {
        parent::setUp();
        $this->root = sys_get_temp_dir().'/i38-git-backend-'.bin2hex(random_bytes(16));
        mkdir($this->root, 0700);
        mkdir($this->root.'/template', 0700);
        $this->native(['git', 'init', '--bare', '--initial-branch=main', '--template='.$this->root.'/template', $this->root.'/fixture.git']);
        $this->configure('http.getanyfile', 'false');
        $this->configure('http.receivepack', 'false');
    }

    protected function tearDown(): void
    {
        try {
            if (isset($this->root) && is_dir($this->root)) {
                File::deleteDirectory($this->root);
            }
        } finally {
            parent::tearDown();
        }
    }

    private function native(array $command, array $environment = []): string
    {
        $process = new Process(['/usr/bin/env', '-i', 'PATH=/usr/bin:/bin', 'LANG=C.UTF-8', 'HOME='.$this->root,
            'GIT_CONFIG_NOSYSTEM=1', 'GIT_CONFIG_GLOBAL=/dev/null', ...$environment, '/usr/bin/timeout', '--kill-after=1', '5', ...$command], $this->root, timeout: 7);
        $process->run();
        $this->assertSame(0, $process->getExitCode(), 'Synthetic native Git operation must complete.');

        return $process->getOutput();
    }

    private function configure(string $name, string $value): void
    {
        $this->native(['git', '--git-dir='.$this->root.'/fixture.git', 'config', $name, $value]);
    }

    private function discovery(string $service, bool $authenticated = false): string
    {
        return $this->native(['git', 'http-backend'], ['REQUEST_METHOD=GET', 'GIT_PROJECT_ROOT='.$this->root,
            'PATH_INFO=/fixture.git/info/refs', 'QUERY_STRING=service='.$service,
            ...($authenticated ? ['REMOTE_USER=synthetic-fixture'] : [])]);
    }

    public function test_export_is_explicit_and_native_read_discovery_is_not_application_authorization(): void
    {
        $this->assertStringContainsString('Status: 404', $this->discovery('git-upload-pack'));
        touch($this->root.'/fixture.git/git-daemon-export-ok');
        $response = $this->discovery('git-upload-pack');
        $this->assertStringContainsString('Content-Type: application/x-git-upload-pack-advertisement', $response);
        $this->assertStringContainsString("001e# service=git-upload-pack\n0000", $response);
        // The raw exported backend permits anonymous discovery. A future ingress
        // must authorize reads before invoking it; export is never a grant.
        $this->configure('http.uploadpack', 'false');
        $this->assertStringContainsString('Status: 403', $this->discovery('git-upload-pack'));
    }

    public function test_explicit_receive_deny_survives_an_authenticated_cgi_identity(): void
    {
        touch($this->root.'/fixture.git/git-daemon-export-ok');
        foreach ([false, true] as $authenticated) {
            $response = $this->discovery('git-receive-pack', $authenticated);
            $this->assertStringContainsString('Status: 403', $response);
            $this->assertStringNotContainsString('application/x-git-receive-pack-advertisement', $response);
        }
    }

    public function test_dumb_head_is_disabled_without_hiding_smart_discovery(): void
    {
        touch($this->root.'/fixture.git/git-daemon-export-ok');
        $response = $this->native(['git', 'http-backend'], ['REQUEST_METHOD=GET', 'GIT_PROJECT_ROOT='.$this->root,
            'PATH_INFO=/fixture.git/HEAD', 'QUERY_STRING=']);
        $this->assertStringContainsString('Status: 403', $response);
        $this->assertStringNotContainsString('ref: refs/heads/main', $response);
        $this->assertStringContainsString('application/x-git-upload-pack-advertisement', $this->discovery('git-upload-pack'));
    }
}
