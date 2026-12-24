<?php

require __DIR__.'/phase4c3a.php';

ini_set('display_errors', '0');
ini_set('log_errors', '0');

$stage = 'configuration';
try {
    $mode = $argv[1] ?? '';
    requireThat(in_array($mode, ['preflight', 'apply', 'verify'], true), 'Invalid mode');
    require 'web/vendor/autoload.php';
    foreach (array_keys(getenv()) as $key) {
        requireThat(!preg_match('/^(DB_|PG[A-Z])|^APP_(ENV|CONFIG_CACHE)$/iD', $key), 'Inherited configuration override');
    }
    requireHostedProfile();
    $dir = getenv('ASSOCMAP_4C3B_BACKUP_DIRECTORY') ?: '';
    $checksum = getenv('ASSOCMAP_4C3B_BACKUP_SHA256') ?: '';
    requireThat(isPrivateBackupDirectory($dir) && preg_match('/\A[a-f0-9]{64}\z/', $checksum) === 1,
        'Set the approved Phase 4C.3B backup directory and SHA-256 from the private manifest');
    $login = 'postgres.'.TARGET_REF;
    requireThat(is_readable('web/.env.supabase'), 'Development environment file is unavailable');
    $env = Dotenv\Dotenv::parse(file_get_contents('web/.env.supabase'));
    requireThat(is_readable(TARGET_CA) && !file_exists('web/bootstrap/cache/config.php')
        && ($env['DB_CONNECTION'] ?? '') === 'pgsql' && ($env['DB_HOST'] ?? '') === TARGET_HOST
        && ($env['DB_DATABASE'] ?? '') === 'postgres' && (string) ($env['DB_PORT'] ?? '5432') === '5432'
        && ($env['DB_USERNAME'] ?? '') === $login && !empty($env['DB_PASSWORD'])
        && empty($env['DB_URL']) && empty($env['DB_SOCKET']) && empty($env['APP_CONFIG_CACHE']), 'Unexpected configuration');

    $stage = 'backup and rehearsed allowlist';
    $manifest = json_decode(file_get_contents("$dir/manifest.json"), true, 512, JSON_THROW_ON_ERROR);
    requireThat($manifest['project'] === TARGET_REF && $manifest['schema'] === 'assocmap'
        && $manifest['sha256'] === $checksum && hash_file('sha256', "$dir/assocmap.dump") === $checksum
        && is_file("$dir/project-rehearsal-complete") && count($manifest['ledger']) === 29
        && array_values(array_diff($manifest['pending'], EXCLUDED_MIGRATIONS)) === PROJECT_MIGRATIONS,
        'Backup or rehearsal mismatch');

    foreach (['DB_SSLMODE'=>'verify-full','PGSSLROOTCERT'=>TARGET_CA,'APP_DEBUG'=>'false'] as $key => $value) {
        $_ENV[$key] = $_SERVER[$key] = $value;
        putenv("$key=$value");
    }
    $stage = 'effective Laravel connection';
    $app = require 'web/bootstrap/app.php';
    $app->loadEnvironmentFrom('.env.supabase');
    $kernel = $app->make(Illuminate\Contracts\Console\Kernel::class);
    $kernel->bootstrap();
    requireThat(is_callable([App\Support\ProjectSchema::class, 'membershipAttendanceAvailable']), 'Reduced-schema runtime guard is missing');
    $connection = $app['db']->connection('pgsql');
    $c = $connection->getConfig();
    requireThat($app->environmentFile() === '.env.supabase' && !$app->configurationIsCached()
        && $app['config']->get('database.default') === 'pgsql'
        && empty($c['url']) && empty($c['read']) && empty($c['write']) && $c['host'] === TARGET_HOST
        && (string) $c['port'] === '5432' && $c['database'] === 'postgres' && $c['username'] === $login
        && $c['password'] === $env['DB_PASSWORD'] && $c['search_path'] === 'assocmap'
        && $c['sslmode'] === 'verify-full' && $c['sslrootcert'] === TARGET_CA, 'Unexpected effective configuration');

    $stage = 'TLS and database identity';
    $pdo = $connection->getPdo();
    $pdo->beginTransaction();
    $pdo->exec('SET TRANSACTION ISOLATION LEVEL REPEATABLE READ READ ONLY');
    $pdo->exec("SET LOCAL statement_timeout='15s'");
    requireThat($pdo->query("SELECT current_database()='postgres' AND session_user='postgres'
        AND current_user='postgres' AND current_schemas(false)::text='{assocmap}'
        AND current_setting('server_version')='17.12'
        AND current_setting('transaction_read_only')='on'")->fetchColumn() === true
        && extensions($pdo) === $manifest['extensions'], 'Unexpected server identity or extensions');

    $stage = 'table count, exclusions and ledger';
    $tables = tableNames($pdo);
    $rows = ledger($pdo);
    $applied = array_column($rows, 'migration');
    $migrator = $app['migrator'];
    $files = $migrator->getMigrationFiles(array_merge($migrator->paths(), [$app->databasePath('migrations')]));
    $pending = array_values(array_diff(array_keys($files), $applied));
    requireThat(count($files) === 46 && count(array_unique($applied)) === count($rows)
        && !array_diff($applied, array_keys($files)) && array_slice($rows, 0, 29) === $manifest['ledger']
        && !array_intersect(['association_meetings','meeting_attendance'], $tables)
        && $pdo->query("SELECT EXISTS (SELECT 1 FROM pg_constraint
            WHERE conrelid='assocmap.membership_applications'::regclass
            AND conname='membership_application_verification_check' AND convalidated)
            AND NOT EXISTS (SELECT 1 FROM pg_attribute
            WHERE attrelid='assocmap.membership_applications'::regclass
            AND attname='acceptance_method' AND NOT attisdropped)")->fetchColumn() === true, 'Unexpected schema or ledger');

    if ($mode === 'verify') {
        $added = array_slice($rows, 29);
        requireThat(count($tables) === 51 && count($rows) === 44 && $pending === EXCLUDED_MIGRATIONS
            && array_column($added, 'migration') === PROJECT_MIGRATIONS
            && array_unique(array_map('intval', array_column($added, 'batch'))) === [8], 'Unexpected post-apply state');
        $stage = 'migration status';
        $out = new Symfony\Component\Console\Output\BufferedOutput();
        requireThat($kernel->call('migrate:status', ['--database'=>'pgsql'], $out) === 0, 'Status failed');
        $pdo->commit();
        echo $out->fetch(), "PASS: 51 tables, 44 Ran through batch 8, exactly two excluded migrations Pending.\n";
    } else {
        requireThat(count($tables) === 26 && count($rows) === 29 && max(array_column($rows, 'batch')) == 7
            && $pending === $manifest['pending'], 'Unexpected pre-apply state');
        $pdo->commit();
        if ($mode === 'preflight') {
            echo "PASS: approved development database, verify-full TLS, backup verified, 26 tables, 29 Ran through batch 7.\n";
            echo "Allowlisted files in Laravel order:\n", implode(PHP_EOL, PROJECT_MIGRATIONS), PHP_EOL;
            echo "Excluded files:\n", implode(PHP_EOL, EXCLUDED_MIGRATIONS), PHP_EOL;
        } else {
            $stage = 'project-only migration execution';
            $out = new Symfony\Component\Console\Output\BufferedOutput();
            $paths = array_map(fn ($name) => "database/migrations/$name.php", PROJECT_MIGRATIONS);
            requireThat($kernel->call('migrate', [
                '--database'=>'pgsql','--path'=>$paths,'--force'=>true,'--no-interaction'=>true,
            ], $out) === 0, 'Migration failed');
            echo "Apply exited successfully. Run verification next.\n";
        }
    }
} catch (Throwable $failure) {
    fwrite(STDERR, "STOP: $stage failed. Do not proceed or retry automatically.\n");
    exit(1);
}
