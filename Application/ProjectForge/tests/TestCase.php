<?php

namespace Tests;

use Illuminate\Foundation\Testing\TestCase as BaseTestCase;

abstract class TestCase extends BaseTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        // Existing isolated claim tests deliberately use local synthetic PEMs.
        // Real fixtures configure JWKS; production never permits this test mode.
        config(['identity.allow_static_test_key' => true]);
    }
}
