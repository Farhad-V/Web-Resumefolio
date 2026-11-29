<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class ExampleTest extends TestCase
{
    public function test_health_and_inertia_entry_respond(): void
    {
        $this->get('/up')->assertOk();
        $this->get('/')->assertOk()->assertInertia(fn (Assert $page) => $page
            ->component('Welcome')
            ->where('appName', 'Resumefolio Core')
        );
    }

    public function test_private_files_and_configuration_are_not_public(): void
    {
        $name = 'setup-'.Str::uuid().'.txt';
        try {
            Storage::disk('local')->put($name, 'synthetic private fixture');
            $this->get('/storage/'.$name)->assertNotFound();
            $this->get('/storage/app/private/'.$name)->assertNotFound();
            $this->get('/.env')->assertNotFound();
            $this->get('/composer.json')->assertNotFound();
        } finally {
            Storage::disk('local')->delete($name);
        }
    }

    public function test_public_authentication_routes_are_not_exposed(): void
    {
        $this->get('/register')->assertNotFound();
        $this->get('/login')->assertNotFound();
    }
}
