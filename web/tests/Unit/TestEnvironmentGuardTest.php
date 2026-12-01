<?php

namespace Tests\Unit;

use Illuminate\Config\Repository;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Tests\Support\TestEnvironmentGuard;

class TestEnvironmentGuardTest extends TestCase
{
    public function test_only_the_validated_connection_remains_available(): void
    {
        $config = $this->sqliteConfiguration();

        TestEnvironmentGuard::isolateConfiguration($config);

        $this->assertSame(['sqlite'], array_keys($config->get('database.connections')));
    }

    #[DataProvider('unsafeSettings')]
    public function test_unsafe_effective_configuration_is_rejected(string $key, mixed $value, string $setting): void
    {
        $config = $this->sqliteConfiguration();
        $config->set($key, $value);

        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage("Unsafe test setting: {$setting}. Use the isolated PHPUnit configuration.");

        TestEnvironmentGuard::isolateConfiguration($config);
    }

    public static function unsafeSettings(): array
    {
        return [
            'database session' => ['session.driver', 'database', 'session.driver'],
            'database session lock' => ['session.block_store', 'database', 'session.block_store'],
            'database URL' => ['database.connections.sqlite.url', 'sqlite:///fixture.sqlite', 'database connection url'],
            'SQLite file' => ['database.connections.sqlite.database', 'fixture.sqlite', 'database connection database'],
            'unrecognized connection' => ['database.default', 'production', 'database.default'],
        ];
    }

    private function sqliteConfiguration(): Repository
    {
        $config = new Repository;
        $config->set('app.env', 'testing');
        $config->set('session.driver', 'array');
        $config->set('cache.default', 'array');
        $config->set('cache.stores.array.driver', 'array');
        $config->set('database.default', 'sqlite');
        $config->set('database.connections', [
            'sqlite' => ['driver' => 'sqlite', 'database' => ':memory:', 'foreign_key_constraints' => true],
            'pgsql' => ['driver' => 'pgsql'],
        ]);

        return $config;
    }
}
