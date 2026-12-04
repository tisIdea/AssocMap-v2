<?php

// Provides shared setup for application tests.

namespace Tests;

use Illuminate\Contracts\Console\Kernel;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;

abstract class TestCase extends BaseTestCase
{
    public function createApplication()
    {
        $app = require dirname(__DIR__).'/bootstrap/app.php';

        // Test configuration comes from PHPUnit, never the application's .env.
        $app->useEnvironmentPath(__DIR__);

        if ($app->configurationIsCached()) {
            throw new \RuntimeException('Clear the Laravel configuration cache before running tests.');
        }

        $this->traitsUsedByTest = array_flip(class_uses_recursive(static::class));

        $app->make(Kernel::class)->bootstrap();

        return $app;
    }
}
