<?php

namespace Tests\Support;

use Illuminate\Config\Repository;
use Illuminate\Foundation\Application;
use RuntimeException;

final class TestEnvironmentGuard
{
    public static function assertProcessIsSafe(): void
    {
        foreach (['DB_URL', 'PGHOSTADDR', 'PGSERVICE', 'PGSERVICEFILE', 'PGSYSCONFDIR', 'PGOPTIONS'] as $key) {
            foreach ([getenv($key), $_SERVER[$key] ?? null, $_ENV[$key] ?? null] as $value) {
                if (! in_array($value, [false, null, ''], true)) {
                    self::reject($key);
                }
            }
        }
    }

    public static function assertConfigIsUncached(Application $app): void
    {
        if (file_exists($app->getCachedConfigPath())) {
            self::reject('cached Laravel configuration');
        }
    }

    public static function isolateConfiguration(#[\SensitiveParameter] Repository $config): void
    {
        self::assertProcessIsSafe();
        $expected = [
            'app.env' => 'testing', 'session.driver' => 'array',
            'cache.default' => 'array', 'cache.stores.array.driver' => 'array',
        ];
        foreach ($expected as $key => $value) {
            if ($config->get($key) !== $value) {
                self::reject($key);
            }
        }
        if (! in_array($config->get('session.block_store'), [null, 'array'], true)) {
            self::reject('session.block_store');
        }

        $name = $config->get('database.default');
        $expected = self::allowedConnection($name);
        $connection = $config->get("database.connections.{$name}");
        if (! is_array($connection)) {
            self::reject('database.connections');
        }

        self::assertConnection($connection, $expected);
        self::assertNoConnectionOverrides($connection);

        // An explicit connection name must also stay inside the selected test database.
        $config->set('database.connections', [$name => $connection]);
        $config->set('filesystems.private_uploads', 'local');
        $config->set('filesystems.disks.r2', ['driver' => 'r2']);
    }

    private static function allowedConnection(mixed $name): array
    {
        return match ($name) {
            'sqlite' => ['driver' => 'sqlite', 'database' => ':memory:', 'foreign_key_constraints' => true],
            'pgsql' => [
                'driver' => 'pgsql', 'host' => '127.0.0.1', 'port' => '55433',
                'database' => 'assocmap_roster_test', 'username' => 'assocmap_roster_test',
                'password' => 'assocmap_roster_test',
                'search_path' => 'assocmap', 'sslmode' => 'disable',
            ],
            default => self::reject('database.default'),
        };
    }

    private static function assertConnection(#[\SensitiveParameter] array $connection, array $expected): void
    {
        foreach ($expected as $key => $value) {
            if (($connection[$key] ?? null) !== $value) {
                self::reject("database connection {$key}");
            }
        }
    }

    private static function assertNoConnectionOverrides(#[\SensitiveParameter] array $connection): void
    {
        foreach (['url', 'read', 'write', 'connect_via_database', 'connect_via_port'] as $key) {
            if (! in_array($connection[$key] ?? null, [null, ''], true)) {
                self::reject("database connection {$key}");
            }
        }
    }

    private static function reject(string $setting): never
    {
        throw new RuntimeException("Unsafe test setting: {$setting}. Use the isolated PHPUnit configuration.");
    }
}
