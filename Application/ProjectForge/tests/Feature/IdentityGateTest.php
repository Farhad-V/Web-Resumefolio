<?php

namespace Tests\Feature;

use Tests\TestCase;

class IdentityGateTest extends TestCase
{
    public function test_default_app_does_not_expose_identity_receivers(): void
    {
        foreach (['/identity/start', '/identity/session', '/api/identity', '/api/v1/repositories'] as $path) {
            $this->getJson($path)->assertNotFound();
        }
        $this->postJson('/identity/logout')->assertNotFound();
        $this->getJson('/identity/git-credentials')->assertNotFound();
        $this->postJson('/identity/git-credentials', ['access' => 'write'])->assertNotFound();
        $this->deleteJson('/identity/git-credentials/018fff01-1234-7000-8000-000000000001')->assertNotFound();
        $this->postJson('/api/git/authorize')->assertNotFound();
        $this->postJson('/api/git/storage')->assertNotFound();
        $this->postJson('/api/git/broker/admit')->assertNotFound();
        $this->postJson('/api/git/broker/finish')->assertNotFound();
    }
}
