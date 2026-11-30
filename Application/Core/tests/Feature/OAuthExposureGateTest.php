<?php

namespace Tests\Feature;

use App\Models\User;
use Laravel\Passport\Contracts\OAuthenticatable;
use Laravel\Passport\PassportServiceProvider;
use Tests\TestCase;

class OAuthExposureGateTest extends TestCase
{
    public function test_normal_boot_keeps_passport_undiscovered_and_oauth_unavailable(): void
    {
        // No ignoreRoutes() or manual provider registration in this test: those
        // would mask an accidental auto-discovery change in normal boot.
        $this->assertArrayNotHasKey(PassportServiceProvider::class, $this->app->getLoadedProviders());
        $this->get('/oauth/authorize')->assertNotFound();
        $this->postJson('/oauth/token', ['grant_type' => 'client_credentials'])->assertNotFound();
        $this->get('/oauth/clients')->assertNotFound();
        $this->assertFalse(is_subclass_of(User::class, OAuthenticatable::class));
    }
}
