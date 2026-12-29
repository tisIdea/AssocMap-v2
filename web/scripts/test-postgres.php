<?php

use App\Support\TestDatabaseTarget;
use Dotenv\Dotenv;
use Dotenv\Exception\InvalidFileException;
use Symfony\Component\Process\Process;
use Tests\Support\TestEnvironmentGuard;

require __DIR__.'/../vendor/autoload.php';

$root = dirname(__DIR__);
$file = $root.'/.env.disposable';
if ($argc < 2 || ! is_readable($file)) {
    fwrite(STDERR, "Use php scripts/test-postgres.php tests/Feature/YourTest.php with a local .env.disposable.\n");
    exit(1);
}
TestEnvironmentGuard::assertProcessIsSafe();
try {
    $profile = Dotenv::parse(file_get_contents($file));
} catch (InvalidFileException) {
    fwrite(STDERR, "Invalid .env.disposable file.\n");
    exit(1);
}

$name = $profile['DB_TEST_DATABASE_NAME'] ?? '';
if (($profile['APP_ENV'] ?? null) !== 'disposable' || ($profile['DB_CONNECTION'] ?? null) !== 'pgsql'
    || empty($profile['DB_DATABASE']) || ! empty($profile['DB_URL']) || empty($profile['DB_USERNAME']) || blank($profile['DB_PASSWORD'] ?? null)
    || ! str_ends_with($name, '_test') || $name === ($profile['DB_DATABASE'] ?? null)
    || ! TestDatabaseTarget::isLocalPostgres([
        'driver' => 'pgsql', 'host' => $profile['DB_HOST'] ?? null, 'port' => $profile['DB_PORT'] ?? null,
        'database' => $name, 'search_path' => 'assocmap', 'sslmode' => $profile['DB_SSLMODE'] ?? null,
    ])) {
    fwrite(STDERR, "Set a separate loopback DB_TEST_DATABASE_NAME ending in _test in .env.disposable.\n");
    exit(1);
}

// Pass only local database settings. PHPUnit supplies its own application key and isolated services.
$settings = array_intersect_key($profile, array_flip([
    'DB_HOST', 'DB_PORT', 'DB_USERNAME', 'DB_PASSWORD', 'DB_SSLMODE', 'DB_TEST_DATABASE_NAME',
]));
$settings['DB_DATABASE'] = $name;
$tests = new Process([PHP_BINARY, 'vendor/bin/phpunit', '-c', 'phpunit.pgsql.xml', ...array_slice($argv, 1)], $root, $settings);
$tests->setTimeout(null);
exit($tests->run(static fn ($type, $output) => fwrite($type === Process::ERR ? STDERR : STDOUT, $output)));
