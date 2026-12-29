<?php

namespace App\Support;

use RuntimeException;

final class TestDatabaseTarget
{
    public static function assertDisposable(#[\SensitiveParameter] array $connection): void
    {
        foreach (['url', 'read', 'write', 'connect_via_database', 'connect_via_port'] as $key) {
            if (! in_array($connection[$key] ?? null, [null, ''], true)) {
                throw new RuntimeException('Test database connection overrides are prohibited.');
            }
        }

        if (($connection['driver'] ?? null) === 'sqlite' && ($connection['database'] ?? null) === ':memory:') {
            return;
        }

        $expected = env('DB_TEST_DATABASE_NAME');
        if (! is_string($expected) || ! str_ends_with($expected, '_test')
            || ($connection['database'] ?? null) !== $expected || ! self::isLocalPostgres($connection)) {
            throw new RuntimeException('Unsafe test database. Use a loopback PostgreSQL database matching DB_TEST_DATABASE_NAME ending in _test.');
        }
    }

    public static function isLocalPostgres(#[\SensitiveParameter] array $connection): bool
    {
        foreach (['PGHOSTADDR', 'PGSERVICE', 'PGSERVICEFILE', 'PGSYSCONFDIR', 'PGOPTIONS'] as $key) {
            if (getenv($key) !== false && getenv($key) !== '') {
                return false;
            }
        }

        $port = (string) ($connection['port'] ?? '');
        $name = $connection['database'] ?? null;

        return ($connection['driver'] ?? null) === 'pgsql'
            && in_array($connection['host'] ?? null, ['127.0.0.1', '::1'], true)
            && preg_match('/\A[1-9][0-9]{0,4}\z/', $port) === 1 && (int) $port <= 65535
            && is_string($name) && strlen($name) <= 63
            && preg_match('/\A[a-z][a-z0-9_]*_(test|disposable)\z/', $name) === 1
            && ($connection['search_path'] ?? null) === 'assocmap'
            && ($connection['sslmode'] ?? null) === 'disable'
            && ($connection['charset'] ?? 'utf8') === 'utf8'
            && blank($connection['sslrootcert'] ?? null);
    }
}
