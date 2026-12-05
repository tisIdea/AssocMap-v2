<?php

// Provides shared setup for application tests.

namespace Tests;

use Illuminate\Contracts\Console\Kernel;
use Illuminate\Foundation\Bootstrap\LoadConfiguration;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Tests\Support\TestEnvironmentGuard;

abstract class TestCase extends BaseTestCase
{
    public function createApplication()
    {
        TestEnvironmentGuard::assertProcessIsSafe();
        $app = require dirname(__DIR__).'/bootstrap/app.php';

        // Test configuration comes from PHPUnit, never the application's .env.
        $app->useEnvironmentPath(__DIR__);

        TestEnvironmentGuard::assertConfigIsUncached($app);
        $app->beforeBootstrapping(LoadConfiguration::class, TestEnvironmentGuard::assertConfigIsUncached(...));
        $app->afterBootstrapping(LoadConfiguration::class, function ($app): void {
            TestEnvironmentGuard::isolateConfiguration($app['config']);
        });

        $this->traitsUsedByTest = array_flip(class_uses_recursive(static::class));

        $app->make(Kernel::class)->bootstrap();

        return $app;
    }
}
