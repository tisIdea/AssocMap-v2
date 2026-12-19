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

    public function test_postgres_target_requires_an_explicit_test_name_and_direct_host(): void
    {
        $environment = [
            'DB_TEST_DATABASE_NAME' => 'assocmap_activation_test',
            'DB_TEST_HOST' => 'db.synthetic.supabase.co',
        ];
        $original = array_intersect_key($_ENV, $environment);
        $_ENV = $environment + $_ENV;
        $connection = [
            'driver' => 'pgsql', 'host' => 'db.synthetic.supabase.co', 'port' => '5432',
            'database' => 'assocmap_activation_test', 'search_path' => 'assocmap', 'sslmode' => 'require',
        ];

        try {
            \App\Support\TestDatabaseTarget::assertDisposable($connection);
            foreach ([
                ['database' => 'postgres'],
                ['host' => 'aws.synthetic.pooler.supabase.com'],
                ['port' => '6543'],
                ['url' => 'pgsql://synthetic.invalid/postgres'],
            ] as $override) {
                try {
                    \App\Support\TestDatabaseTarget::assertDisposable($override + $connection);
                    $this->fail('The guard accepted an unsafe connection.');
                } catch (\RuntimeException $error) {
                    $this->assertStringContainsString('database', $error->getMessage());
                }
            }
        } finally {
            $_ENV = $original + array_diff_key($_ENV, $environment);
        }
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
