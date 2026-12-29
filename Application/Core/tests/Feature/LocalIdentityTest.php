<?php

namespace Tests\Feature;

use App\Identity\LocalIdentity;
use Tests\TestCase;

class LocalIdentityTest extends TestCase
{
    public function test_loopback_requires_explicit_local_mode_and_exact_development_target(): void
    {
        config(['identity.enabled' => true, 'identity.local_loopback' => true,
            'identity.issuer' => LocalIdentity::CORE, 'identity.redirect' => LocalIdentity::FORGE.'/identity/callback',
            'app.url' => 'http://127.0.0.1:8180', 'database.default' => 'mysql',
            'database.connections.mysql.host' => 'core-db', 'database.connections.mysql.port' => 3306,
            'database.connections.mysql.database' => 'resumefolio_core_dev', 'database.connections.mysql.username' => 'rf_core']);
        $this->assertFalse(LocalIdentity::enabled());
        $this->app->instance('env', 'production');
        $this->assertFalse(LocalIdentity::enabled());
        $this->app->instance('env', 'local');
        $this->assertTrue(LocalIdentity::enabled());
        foreach (['identity.enabled' => false, 'identity.local_loopback' => false,
            'identity.issuer' => 'http://example.test:8180', 'identity.redirect' => 'http://127.0.0.1:8181/other',
            'app.url' => 'http://example.test', 'database.connections.mysql.database' => 'unexpected'] as $name => $invalid) {
            $original = config($name);
            config([$name => $invalid]);
            $this->assertFalse(LocalIdentity::enabled());
            config([$name => $original]);
        }
        $this->assertTrue(LocalIdentity::enabled());
        $this->app->instance('env', 'testing');
    }
}
