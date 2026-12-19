<?php

namespace App\Support;

use RuntimeException;

final class TestDatabaseTarget
{
    public static function assertDisposable(array $connection): void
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
        $host = $connection['host'] ?? null;
        $port = (string) ($connection['port'] ?? '');
        $loopback = $host === '127.0.0.1' && $port === '55433';
        $directSupabase = is_string($host) && $host === env('DB_TEST_HOST')
            && preg_match('/\Adb\.[a-z0-9]+\.supabase\.co\z/', $host) === 1
            && $port === '5432' && in_array($connection['sslmode'] ?? null, ['require', 'verify-ca', 'verify-full'], true);

        if (($connection['driver'] ?? null) !== 'pgsql'
            || ! is_string($expected) || preg_match('/\A[a-z][a-z0-9_]*_test\z/', $expected) !== 1
            || ($connection['database'] ?? null) !== $expected || (! $loopback && ! $directSupabase)
            || ($connection['search_path'] ?? null) !== 'assocmap') {
            throw new RuntimeException('Unsafe test database. Use an explicit DB_TEST_DATABASE_NAME ending in _test and an approved direct connection.');
        }
    }
}
