<?php

namespace Tests;

use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Foundation\Testing\WithCachedConfig;
use Illuminate\Foundation\Testing\WithCachedRoutes;
use Illuminate\Http\Request;

abstract class TestCase extends BaseTestCase
{
    /*
     * Speed of the suite: each test boots a new application. With
     * WithCachedConfig / WithCachedRoutes the config files and the route
     * files are loaded once per process and reused by every test, instead of
     * being read again for each one. A config([...]) or environment change
     * inside a test still only affects that test.
     */
    use WithCachedConfig;
    use WithCachedRoutes;

    protected function setUp(): void
    {
        parent::setUp();

        // Pages live in resources/js/pages (lowercase). With this path
        // assertInertia() also checks that the Vue component exists, on any
        // filesystem (the package default "js/Pages" only works on Windows).
        config(['inertia.testing.page_paths' => [resource_path('js/pages')]]);
    }

    /*
     * Symfony keeps the trusted hosts in a static property that outlives the
     * application of each test. A test that runs a request as "production"
     * (TrustHosts is active there) would leave the host patterns of its APP_URL
     * for every later test, whose requests to another host fail with 400
     * (order-dependent failures in a full run).
     */
    protected function tearDown(): void
    {
        Request::setTrustedHosts([]);

        parent::tearDown();
    }
}
