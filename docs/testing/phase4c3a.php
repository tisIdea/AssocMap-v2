<?php
ini_set('display_errors', 'stderr');
ini_set('zend.exception_ignore_args', '1');

const PG_BIN = 'C:/Program Files/PostgreSQL/17/bin/';
define('TARGET_REF', getenv('ASSOCMAP_4C3A_PROJECT_REF') ?: '');
define('TARGET_HOST', getenv('ASSOCMAP_4C3A_POOLER_HOST') ?: '');
define('TARGET_CA', getenv('ASSOCMAP_4C3A_CA_PATH') ?: '');
const LOCAL_DB = 'assocmap_phase4c3a';
const PROJECT_MIGRATIONS = [
    '2026_11_30_000002_create_commodities_table',
    '2026_11_30_000003_create_projects_table',
    '2026_12_01_000003_create_project_visits_table',
    '2026_12_01_000008_create_project_activity_tables',
    '2026_12_01_000009_create_project_sites_table',
    '2026_12_04_000002_add_project_input_receipts',
    '2026_12_07_000001_create_project_production_cycles',
    '2026_12_07_000002_create_project_harvests_table',
    '2026_12_07_000003_create_project_finance_tables',
    '2026_12_07_000004_create_project_issues_table',
    '2026_12_16_000002_extend_project_management_workflow',
    '2026_12_16_000003_create_project_photos_table',
    '2026_12_20_000002_allow_documented_zero_final_after_partial_harvest',
    '2026_12_21_000001_create_project_receipt_operations',
    '2026_12_22_000001_add_project_site_and_inspection_retry_keys',
];
const EXCLUDED_MIGRATIONS = [
    '2026_12_02_000002_restore_membership_meetings',
    '2026_12_18_000005_restore_sqlite_membership_sex_validation',
];

function requireThat(bool $condition, string $message): void
{
    if (!$condition) {
        throw new LogicException($message);
    }
}

function requireHostedProfile(): void
{
    requireThat(preg_match('/\A[a-z0-9]{20}\z/', TARGET_REF) === 1
        && preg_match('/\A[a-z0-9-]+\.pooler\.supabase\.com\z/', TARGET_HOST) === 1
        && !str_contains(TARGET_CA, ';') && !str_contains(TARGET_CA, "\0")
        && is_readable(TARGET_CA), 'Set the approved Phase 4C.3A project, pooler hostname and CA path');
}

function isPrivateBackupDirectory(string $directory): bool
{
    $path = realpath($directory);
    $configuredRoot = getenv('ASSOCMAP_4C3A_BACKUP_ROOT') ?: '';
    $root = $configuredRoot === '' ? false : realpath($configuredRoot);

    return $directory !== '' && $path !== false && $root !== false && is_dir($path)
        && !is_link($directory) && strcasecmp(dirname($path), $root) === 0
        && preg_match('/\Aassocmap-dev-\d{8}T\d{6}Z-[0-9a-f]{8}\z/', basename($path)) === 1;
}

function pg(string $tool, array $args, array $overrides = [], string $input = 'NUL'): string
{
    $environment = array_filter(getenv(), fn ($key) => !preg_match('/^PG[A-Z]/i', $key), ARRAY_FILTER_USE_KEY);
    // A Windows server started by pg_ctl can inherit stdout and hold a pipe open.
    $capture = $tool === 'pg_ctl' ? tempnam(getenv('ASSOCMAP_4C3A_DIRECTORY'), 'pgctl-') : null;
    requireThat($capture !== false, 'Could not allocate a private pg_ctl output file');
    $process = proc_open(
        [PG_BIN.$tool.'.exe', ...$args],
        [0 => ['file', $input, 'r'], 1 => $capture === null ? ['pipe', 'w'] : ['file', $capture, 'w'], 2 => ['redirect', 1]],
        $pipes, null, $overrides + $environment, ['bypass_shell' => true]
    );
    requireThat(is_resource($process), "$tool could not start");
    if ($capture === null) {
        $output = stream_get_contents($pipes[1]);
        fclose($pipes[1]);
    }
    $exit = proc_close($process);
    if ($capture !== null) {
        $output = file_get_contents($capture);
    }
    if ($exit !== 0) {
        $reason = 'diagnostics withheld';
        foreach (['password authentication failed', 'no password supplied', 'Permission denied',
            'Access is denied', 'restricted token', 'certificate', 'timeout expired',
            'could not connect', 'already exists', 'unsupported version'] as $category) {
            if (stripos($output, $category) !== false) {
                $reason = $category;
                break;
            }
        }
        throw new LogicException("$tool exited $exit ($reason)");
    }
    return $output;
}

function query(PDO $db, string $sql): array
{
    return $db->query($sql)->fetchAll(PDO::FETCH_ASSOC);
}

function ledger(PDO $db): array
{
    return query($db, 'SELECT id, migration, batch FROM assocmap.migrations ORDER BY id');
}

function tableNames(PDO $db): array
{
    return $db->query("SELECT tablename FROM pg_tables WHERE schemaname='assocmap' ORDER BY tablename")->fetchAll(PDO::FETCH_COLUMN);
}

function snapshot(PDO $db, array $tables, ?int $lastLedgerId = null, bool $omitAcceptance = false): array
{
    $result = [];
    foreach ($tables as $name) {
        requireThat((bool) preg_match('/^[a-z_][a-z0-9_]*$/D', $name), 'Unexpected table name');
        $where = $lastLedgerId !== null && $name === 'migrations' ? ' WHERE id <= '.(int) $lastLedgerId : '';
        $value = $omitAcceptance && $name === 'membership_applications' ? "to_jsonb(t) - 'acceptance_method'" : 'to_jsonb(t)';
        $result[$name] = query($db, "SELECT count(*) AS rows, md5(coalesce(string_agg(digest, '' ORDER BY digest COLLATE \"C\"), '')) AS digest
            FROM (SELECT md5(($value)::text) AS digest FROM assocmap.\"$name\" t$where) AS content")[0];
    }
    return $result;
}

function extensions(PDO $db): array
{
    return query($db, "SELECT e.extname, e.extversion, n.nspname
        FROM pg_extension e JOIN pg_namespace n ON n.oid=e.extnamespace
        WHERE e.extname IN ('postgis','btree_gist') ORDER BY e.extname");
}

function assertBaseline(array $tables, array $rows): array
{
    $paths = glob('web/database/migrations/*.php');
    $names = array_map(fn ($path) => basename($path, '.php'), $paths);
    sort($names, SORT_STRING);
    $applied = array_column($rows, 'migration');
    $pending = array_values(array_diff($names, $applied));
    requireThat(count($tables) === 26 && count($rows) === 29 && count(array_unique($applied)) === 29
        && max(array_column($rows, 'batch')) === 7 && count($paths) === 46 && count($pending) === 17
        && !array_diff($applied, $names), 'Baseline or pending migration set changed');
    return $pending;
}

function backup(string $directory): void
{
    requireHostedProfile();
    $config = Dotenv\Dotenv::parse(file_get_contents('web/.env.supabase'));
    $login = 'postgres.'.TARGET_REF;
    requireThat(($config['DB_CONNECTION'] ?? '') === 'pgsql' && ($config['DB_HOST'] ?? '') === TARGET_HOST
        && (string) ($config['DB_PORT'] ?? '5432') === '5432' && ($config['DB_DATABASE'] ?? '') === 'postgres'
        && ($config['DB_USERNAME'] ?? '') === $login && !empty($config['DB_PASSWORD'])
        && empty($config['DB_URL']) && empty($config['APP_CONFIG_CACHE']) && empty($config['DB_SOCKET'])
        && is_readable(TARGET_CA), 'Hosted configuration or certificate failed preflight');
    foreach (array_keys(getenv()) as $key) {
        requireThat(!preg_match('/^(DB_|PG[A-Z])|^(APP_CONFIG_CACHE|APP_ENV)$/iD', $key), 'Unexpected inherited DB or configuration override');
    }
    requireThat(!file_exists('web/bootstrap/cache/config.php'), 'Laravel configuration cache exists');
    $pdo = new PDO('pgsql:host='.TARGET_HOST.';port=5432;dbname=postgres;sslmode=verify-full;sslrootcert='.TARGET_CA.';connect_timeout=10',
        $login, $config['DB_PASSWORD']);
    $pdo->exec("BEGIN ISOLATION LEVEL REPEATABLE READ READ ONLY");
    try {
        $pdo->exec("SET LOCAL statement_timeout='30s'; SET LOCAL lock_timeout='5s'; SET LOCAL TIME ZONE 'UTC'; SET LOCAL search_path=assocmap");
        $identity = query($pdo, "SELECT current_database() AS db, current_user AS role, session_user AS login,
            current_setting('server_version') AS version, current_setting('transaction_read_only') AS read_only, current_schema() AS schema")[0];
        requireThat($identity === ['db'=>'postgres','role'=>'postgres','login'=>'postgres','version'=>'17.12','read_only'=>'on','schema'=>'assocmap'],
            'TLS-verified endpoint returned an unexpected database identity');
        $ext = extensions($pdo);
        requireThat($ext === [
            ['extname'=>'btree_gist','extversion'=>'1.7','nspname'=>'extensions'],
            ['extname'=>'postgis','extversion'=>'3.3.7','nspname'=>'extensions'],
        ], 'Hosted extension versions or placement changed');
        echo "Verified the approved development database over verify-full TLS. PostgreSQL 17.12, read-only.\n";
        $tables = tableNames($pdo);
        $rows = ledger($pdo);
        $pending = assertBaseline($tables, $rows);
        $data = snapshot($pdo, $tables);
        $export = $pdo->query('SELECT pg_export_snapshot()')->fetchColumn();
        requireThat((bool) preg_match('/^[0-9A-F-]+$/Di', $export), 'Invalid snapshot identifier');
        $archive = $directory.'/assocmap.dump';
        pg('pg_dump', ['--no-password','--format=custom','--schema=assocmap','--strict-names',
            '--lock-wait-timeout=5s','--snapshot='.$export,'--file='.$archive], [
            'PGHOST'=>TARGET_HOST,'PGPORT'=>'5432','PGDATABASE'=>'postgres','PGUSER'=>$login,
            'PGPASSWORD'=>$config['DB_PASSWORD'],'PGSSLMODE'=>'verify-full','PGSSLROOTCERT'=>TARGET_CA,
            'PGCONNECT_TIMEOUT'=>'10','PGOPTIONS'=>'-c default_transaction_read_only=on -c statement_timeout=120000',
        ]);
    } finally {
        $pdo->exec('ROLLBACK');
    }
    $catalog = pg('pg_restore', ['--list', $archive]);
    requireThat(preg_match_all('/^\d+; \d+ \d+ TABLE DATA assocmap /m', $catalog) === 26
        && str_contains($catalog, 'TABLE DATA assocmap migrations '), 'Archive TOC missing application data');
    $sha = hash_file('sha256', $archive);
    file_put_contents($directory.'/manifest.json', json_encode([
        'project'=>TARGET_REF, 'schema'=>'assocmap', 'source'=>$identity, 'extensions'=>$ext,
        'restore_prerequisite'=>'Install btree_gist and PostGIS in extensions before restoring assocmap.',
        'sha256'=>$sha, 'snapshot'=>$data, 'ledger'=>$rows, 'pending'=>$pending,
    ], JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR));
    echo "Saved and validated custom-format archive TOC (26 table data entries including the ledger).\n";
    echo "Archive SHA-256: $sha\n";
}

function localConnection(int $port, string $db, string $password): PDO
{
    return new PDO("pgsql:host=127.0.0.1;port=$port;dbname=$db;sslmode=disable;connect_timeout=5", 'postgres', $password);
}

function verifyLocal(PDO $pdo, string $db, int $port, string $dataDirectory, string $marker): void
{
    $identity = query($pdo, "SELECT current_database() AS db,current_user AS role,
        host(inet_server_addr()) AS address,inet_server_port() AS port,
        current_setting('server_version_num')::int AS version,
        current_setting('cluster_name') AS marker,current_setting('data_directory') AS directory")[0];
    $actualPath = realpath($identity['directory']);
    requireThat($identity['db'] === $db && $identity['role'] === 'postgres' && $identity['address'] === '127.0.0.1'
        && (int) $identity['port'] === $port && intdiv((int) $identity['version'], 10000) === 17
        && $identity['marker'] === $marker && $actualPath !== false && $actualPath === realpath($dataDirectory),
        'Local server identity failed. Do not continue.');
}

function syntheticApplication(PDO $pdo): string
{
    $user = (string) Illuminate\Support\Str::uuid7();
    $association = (string) Illuminate\Support\Str::uuid7();
    $membership = (string) Illuminate\Support\Str::uuid7();
    $application = (string) Illuminate\Support\Str::uuid7();
    $pdo->beginTransaction();
    try {
        $pdo->prepare("INSERT INTO assocmap.users(id, first_name, last_name, email, password)
            VALUES (?, 'Rehearsal', 'Verifier', ?, ?)")->execute([$user, "$user@example.invalid", password_hash(bin2hex(random_bytes(24)), PASSWORD_BCRYPT)]);
        $insert = $pdo->prepare("INSERT INTO assocmap.associations(id, name, barangay_id, created_by, archived_at)
            SELECT ?, 'Synthetic Phase 4C.3A', id, ?, now() FROM assocmap.barangays ORDER BY id LIMIT 1");
        $insert->execute([$association, $user]);
        requireThat($insert->rowCount() === 1, 'Rehearsal needs a restored reference barangay');
        $pdo->prepare("INSERT INTO assocmap.memberships(id, association_id, first_name, last_name, birth_date)
            VALUES (?, ?, 'Rehearsal', 'Applicant', DATE '1990-01-01')")->execute([$membership, $association]);
        $pdo->prepare("INSERT INTO assocmap.membership_applications
            (id, association_id, first_name, last_name, birth_date, contact_email, status,
             verified_by, verified_at, decided_by, decided_at, membership_id, consented_at)
            VALUES (?, ?, 'Rehearsal', 'Applicant', DATE '1990-01-01', ?, 'approved', ?, now(), ?, now(), ?, now())")
            ->execute([$application, $association, "$application@example.invalid", $user, $user, $membership]);
        $pdo->commit();
    } catch (Throwable $failure) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $failure;
    }
    return $application;
}

function migrateLocal(string $directory, int $port, string $password, string $dataDirectory, string $marker, bool $projectsOnly, bool $verifyOnly = false): void
{
    $views = "$directory/laravel-storage/framework/views";
    requireThat(is_dir($views) || mkdir($views, 0700, true), 'Cannot create private compiled-view directory');
    $environment = [
        'APP_ENV'=>'phase4c3a','APP_DEBUG'=>'false','APP_CONFIG_CACHE'=>"$directory/nonexistent-config.php",
        'APP_KEY'=>'base64:'.base64_encode(random_bytes(32)),
        'LARAVEL_STORAGE_PATH'=>"$directory/laravel-storage",
        'VIEW_COMPILED_PATH'=>$views,
        'DB_CONNECTION'=>'pgsql','DB_URL'=>'','DB_HOST'=>'127.0.0.1','DB_PORT'=>(string) $port,
        'DB_DATABASE'=>LOCAL_DB,'DB_USERNAME'=>'postgres','DB_PASSWORD'=>$password,'DB_SSLMODE'=>'disable','PGSSLROOTCERT'=>'',
        'CACHE_STORE'=>'file','CACHE_LIMITER'=>'file','SESSION_DRIVER'=>'array','QUEUE_CONNECTION'=>'sync','MAIL_MAILER'=>'array',
    ];
    foreach ($environment as $key => $value) {
        putenv("$key=$value");
        $_ENV[$key] = $_SERVER[$key] = $value;
    }
    $app = require 'web/bootstrap/app.php';
    $app->useEnvironmentPath($directory);
    $app->loadEnvironmentFrom('intentionally-absent.env');
    $kernel = $app->make(Illuminate\Contracts\Console\Kernel::class);
    $kernel->bootstrap();
    $connection = $app['db']->connection('pgsql');
    $config = $connection->getConfig();
    requireThat($app['config']->get('database.default') === 'pgsql' && empty($config['url'])
        && $config['host'] === '127.0.0.1' && (int) $config['port'] === $port && $config['database'] === LOCAL_DB
        && $config['username'] === 'postgres' && $config['search_path'] === 'assocmap' && $config['sslmode'] === 'disable',
        'Effective Laravel configuration failed the rehearsal guard');
    verifyLocal($connection->getPdo(), LOCAL_DB, $port, $dataDirectory, $marker);
    if ($verifyOnly) {
        require __DIR__.'/phase4c3b-regression.php';
        verifyReducedSchemaRuntime($app);
        $app['db']->disconnect('pgsql');
        return;
    }
    foreach (['db:show','migrate'] as $command) {
        verifyLocal($connection->getPdo(), LOCAL_DB, $port, $dataDirectory, $marker);
        $output = new Symfony\Component\Console\Output\BufferedOutput();
        $args = ['--database'=>'pgsql', '--no-interaction'=>true];
        if ($command === 'migrate') {
            $args['--force'] = true;
            if ($projectsOnly) {
                $args['--path'] = array_map(fn ($name) => "database/migrations/$name.php", PROJECT_MIGRATIONS);
            }
        }
        $exit = $kernel->call($command, $args, $output);
        if ($exit !== 0) {
            $result = $output->fetch();
            preg_match('/SQLSTATE\[([A-Z0-9]{5})\]/', $result, $state);
            throw new LogicException("Local $command failed".(isset($state[1]) ? " (SQLSTATE $state[1])" : ''));
        }
    }
    $app['db']->disconnect('pgsql');
}

function verifyAfter(PDO $pdo, array $manifest, array $before, ?string $application): void
{
    $projectsOnly = $application === null;
    $rows = ledger($pdo);
    $tables = tableNames($pdo);
    $added = array_slice($rows, 29);
    $expected = $projectsOnly ? PROJECT_MIGRATIONS : $manifest['pending'];
    requireThat(count($tables) === ($projectsOnly ? 51 : 53) && count($rows) === 29 + count($expected)
        && array_slice($rows, 0, 29) === $manifest['ledger'] && array_column($added, 'migration') === $expected
        && array_unique(array_column($added, 'batch')) === [8], 'Post-migration ledger or table count mismatch');
    $lastId = (int) end($manifest['ledger'])['id'];
    requireThat(snapshot($pdo, array_keys($before), $lastId, !$projectsOnly) === $before, 'Original table data or synthetic fixture changed unexpectedly');
    if ($projectsOnly) {
        requireThat(array_values(array_diff($manifest['pending'], array_column($added, 'migration'))) === EXCLUDED_MIGRATIONS
            && !array_intersect(['association_meetings','meeting_attendance'], $tables)
            && $pdo->query("SELECT NOT EXISTS (SELECT 1 FROM pg_attribute
                WHERE attrelid='assocmap.membership_applications'::regclass AND attname='acceptance_method' AND NOT attisdropped)")->fetchColumn() === true,
            'Excluded migration or membership schema changed');
    } else {
        $check = $pdo->prepare('SELECT acceptance_method FROM assocmap.membership_applications WHERE id=? AND status=\'approved\'');
        $check->execute([$application]);
        requireThat($check->fetchColumn() === 'manual', 'Approved application backfill failed');
    }
    $bad = query($pdo, "SELECT
        (SELECT count(*) FROM pg_constraint c JOIN pg_class t ON t.oid=c.conrelid JOIN pg_namespace n ON n.oid=t.relnamespace WHERE n.nspname='assocmap' AND NOT c.convalidated) AS constraints,
        (SELECT count(*) FROM pg_index i JOIN pg_class t ON t.oid=i.indrelid JOIN pg_namespace n ON n.oid=t.relnamespace WHERE n.nspname='assocmap' AND (NOT i.indisvalid OR NOT i.indisready)) AS indexes")[0];
    requireThat((int) $bad['constraints'] === 0 && (int) $bad['indexes'] === 0, 'Invalid indexes or unvalidated constraints');
    $geo = query($pdo, "SELECT format_type(a.atttypid,a.atttypmod) AS type, a.attgenerated, pg_get_expr(d.adbin,d.adrelid) AS expression
        FROM pg_attribute a JOIN pg_attrdef d ON d.adrelid=a.attrelid AND d.adnum=a.attnum
        WHERE a.attrelid='assocmap.project_sites'::regclass AND a.attname='geom'")[0] ?? [];
    requireThat(($geo['type'] ?? '') === 'extensions.geometry(Point,4326)' && $geo['attgenerated'] === 's'
        && str_contains($geo['expression'], 'extensions.st_setsrid(extensions.st_makepoint(longitude, latitude), 4326)'),
        'Unexpected generated site geometry');
    $spatial = query($pdo, 'SELECT extensions.st_srid(extensions.st_setsrid(extensions.st_makepoint(124,10),4326)) AS srid')[0];
    requireThat((int) $spatial['srid'] === 4326, 'PostGIS expression did not return SRID 4326');
    $security = query($pdo, "SELECT
        (SELECT count(*) FROM pg_class WHERE relnamespace='assocmap'::regnamespace AND relrowsecurity
            AND relname IN ('project_sites','project_unit_inspections','project_audit_logs','project_input_receipts','project_receipt_operations','association_meetings','meeting_attendance','membership_applications')) AS protected_tables,
        (SELECT count(*) FROM pg_trigger t JOIN pg_proc p ON p.oid=t.tgfoid
            WHERE t.tgrelid IN ('assocmap.project_audit_logs'::regclass,'assocmap.project_input_receipts'::regclass)
            AND t.tgname IN ('project_audit_append_only','project_receipts_append_only','project_audit_no_truncate','project_receipt_no_truncate')
            AND t.tgenabled='O' AND ((t.tgname LIKE '%no_truncate' AND t.tgtype=34) OR (t.tgname LIKE '%append_only' AND t.tgtype=27))
            AND p.pronamespace='assocmap'::regnamespace AND p.proname='reject_project_history_change'
            AND NOT p.prosecdef AND p.prosrc LIKE '%RAISE EXCEPTION%') AS append_guards")[0];
    requireThat((int) $security['protected_tables'] === ($projectsOnly ? 6 : 8) && (int) $security['append_guards'] === 4, 'RLS or append-only audit guard verification failed');
    if ($projectsOnly) {
        echo "Verified 51 tables, 44 migrations through batch 8 and exactly two pending. All 26 original table digests matched, accounting for the added ledger rows.\n";
        echo "Verified constraints, indexes, generated geometry, RLS and four append-only guards.\n";
        return;
    }
    echo "Verified 53 tables, 46 migrations through batch 8 and zero pending. All 26 baseline tables matched after accounting for the fixture, ledger additions and acceptance column.\n";
    echo "Approved fixture backfilled to manual. Constraints, indexes, PostGIS geometry, RLS and four append-only guards verified.\n";
}

function restoreArchive(string $archive, string $directory, int $port, string $password): void
{
    $connection = ['--no-password','--host=127.0.0.1','--port='.$port,'--username=postgres','--dbname='.LOCAL_DB];
    $environment = ['PGPASSWORD'=>$password,'PGSSLMODE'=>'disable','PGCONNECT_TIMEOUT'=>'5'];
    // Supabase exports pg_attver as a column reloption. Stock PostgreSQL 17 cannot interpret it.
    // Leave the archive intact. Remove only standalone statements for that option from local pre-data.
    $preData = "$directory/".bin2hex(random_bytes(12)).'-predata.sql';
    try {
        pg('pg_restore', ['--section=pre-data','--no-owner','--no-privileges','--file='.$preData,$archive]);
        $schema = file_get_contents($preData);
        $pattern = '/^ALTER TABLE ONLY assocmap\.[a-z_][a-z0-9_]* ALTER COLUMN (?:[a-z_][a-z0-9_]*|"[a-z_][a-z0-9_]*") SET \(pg_attver=[0-9]+\);\r?\n/m';
        $schema = preg_replace($pattern, '', $schema, -1, $removed);
        requireThat($schema !== null && !preg_match('/\bpg_attver\b/', $schema), 'Pre-data contains an unhandled Supabase pg_attver clause');
        file_put_contents($preData, $schema);
        pg('psql', [...$connection,'-X','--single-transaction','--set=ON_ERROR_STOP=1','--quiet','--file='.$preData], $environment);
        pg('pg_restore', [...$connection,'--section=data','--section=post-data','--single-transaction','--exit-on-error',
            '--no-owner','--no-privileges',$archive], $environment);
        echo "Local replay omitted $removed Supabase pg_attver column options. The original archive is unchanged.\n";
    } finally {
        if (is_file($preData)) {
            unlink($preData);
        }
    }
}

function rehearse(string $directory, bool $projectsOnly = false, bool $verifyOnly = false): void
{
    requireThat(preg_match('/\A[a-z0-9]{20}\z/', TARGET_REF) === 1, 'Set the approved Phase 4C.3A project reference');
    $archive = "$directory/assocmap.dump";
    $manifestPath = "$directory/manifest.json";
    requireThat(is_file($archive) && is_file($manifestPath), 'Completed backup and manifest are required');
    $manifest = json_decode(file_get_contents($manifestPath), true, 512, JSON_THROW_ON_ERROR);
    requireThat($manifest['project'] === TARGET_REF && $manifest['schema'] === 'assocmap'
        && hash_file('sha256', $archive) === $manifest['sha256'], 'Backup archive integrity check failed');
    $completion = $projectsOnly ? 'project-rehearsal-complete' : 'rehearsal-complete';
    requireThat(is_file("$directory/$completion") === $verifyOnly, 'Unexpected rehearsal completion state');
    if ($projectsOnly) {
        requireThat(array_values(array_diff($manifest['pending'], EXCLUDED_MIGRATIONS)) === PROJECT_MIGRATIONS,
            'Project allowlist differs from the restored pending set');
    }
    $resume = $verifyOnly ? trim(file_get_contents("$directory/$completion")) : (getenv('ASSOCMAP_4C3A_RESUME') ?: '');
    requireThat(!$verifyOnly || $resume !== '', 'Missing completed rehearsal cluster name');
    requireThat($resume === '' || (bool) preg_match('/^rehearsal-pg17-[0-9a-f]{8}$/D', $resume), 'Invalid rehearsal cluster name');
    $dataDirectory = "$directory/".($resume ?: 'rehearsal-pg17-'.bin2hex(random_bytes(4)));
    if ($resume !== '') {
        $opts = file_get_contents($dataDirectory.'/postmaster.opts');
        requireThat(!is_link($dataDirectory) && !file_exists($dataDirectory.'/postmaster.pid')
            && trim(file_get_contents($dataDirectory.'/PG_VERSION')) === '17'
            && str_contains(str_replace('\\', '/', $opts), $dataDirectory)
            && (bool) preg_match('/cluster_name=assocmap4c3a_[0-9a-f]{16}/', $opts)
            && (bool) preg_match('/Database cluster state:\s+shut down\s*$/m', pg('pg_controldata', [$dataDirectory])),
            'Resume requires a verified, cleanly stopped rehearsal cluster');
    } else {
        requireThat(!file_exists($dataDirectory) && !is_link($dataDirectory), 'Rehearsal cluster path already exists');
    }
    $marker = 'assocmap4c3a_'.bin2hex(random_bytes(8));
    $password = bin2hex(random_bytes(32));
    $pwFile = "$directory/".bin2hex(random_bytes(16)).'.pw';
    $handle = fopen($pwFile, 'x');
    requireThat(is_resource($handle), 'Could not create private initdb password file');
    fwrite($handle, ($resume === '' ? $password : "ALTER ROLE postgres PASSWORD '$password';").PHP_EOL);
    fclose($handle);
    try {
        if ($resume === '') {
            pg('initdb', ['-D',$dataDirectory,'--username=postgres','--auth=scram-sha-256','--encoding=UTF8','--locale=C','--pwfile='.$pwFile]);
        } else {
            pg('postgres', ['--single','-D',$dataDirectory,'-c','log_min_error_statement=panic','postgres'], [], $pwFile);
        }
    } finally {
        unlink($pwFile);
    }
    $socket = stream_socket_server('tcp://127.0.0.1:0');
    requireThat(is_resource($socket), 'Could not reserve a loopback port');
    $port = (int) substr(strrchr(stream_socket_get_name($socket, false), ':'), 1);
    fclose($socket);
    $pdo = $maintenance = null;
    $verified = false;
    $stage = 'starting isolated server';
    try {
        pg('pg_ctl', ['start','-D',$dataDirectory,'-l',$dataDirectory.'/server.log',
            '-o',"-h 127.0.0.1 -p $port -c cluster_name=$marker -c TimeZone=UTC -c log_min_error_statement=panic",
            '-w','-t','35']);
        $maintenance = localConnection($port, 'postgres', $password);
        verifyLocal($maintenance, 'postgres', $port, $dataDirectory, $marker);
        $verified = true;
        $stage = 'creating dedicated rehearsal database';
        if ($resume === '') {
            $maintenance->exec('CREATE DATABASE '.LOCAL_DB.' TEMPLATE template0');
        }
        $pdo = localConnection($port, LOCAL_DB, $password);
        verifyLocal($pdo, LOCAL_DB, $port, $dataDirectory, $marker);
        if ($verifyOnly) {
            $stage = 'reduced-schema regression and preservation';
            $pdo->exec("SET search_path=assocmap; SET TIME ZONE 'UTC'");
            verifyAfter($pdo, $manifest, $manifest['snapshot'], null);
            migrateLocal($directory, $port, $password, $dataDirectory, $marker, true, true);
            verifyAfter($pdo, $manifest, $manifest['snapshot'], null);
            return;
        }
        requireThat($pdo->query("SELECT to_regnamespace('assocmap') IS NULL")->fetchColumn() === true, 'Rehearsal database already has application objects');
        if ($resume === '') {
            $pdo->exec("CREATE SCHEMA extensions; CREATE EXTENSION btree_gist WITH SCHEMA extensions; CREATE EXTENSION postgis WITH SCHEMA extensions");
        }
        $localExtensions = extensions($pdo);
        echo 'Rehearsal extensions: '.implode(', ', array_map(fn ($x) => $x['extname'].' '.$x['extversion'].' in '.$x['nspname'], $localExtensions))."\n";
        $stage = 'restoring archive';
        verifyLocal($pdo, LOCAL_DB, $port, $dataDirectory, $marker);
        restoreArchive($archive,$directory,$port,$password);
        $pdo->exec("SET search_path=assocmap; SET TIME ZONE 'UTC'");
        $tables = tableNames($pdo);
        $rows = ledger($pdo);
        requireThat(assertBaseline($tables, $rows) === $manifest['pending'] && $rows === $manifest['ledger']
            && snapshot($pdo,$tables) === $manifest['snapshot'], 'Restored baseline differs from the hosted backup snapshot');
        echo "Restored all 26 tables and the 29-entry batch-7 ledger. Counts and digests matched the hosted snapshot.\n";
        $stage = 'synthetic approved application';
        verifyLocal($pdo, LOCAL_DB, $port, $dataDirectory, $marker);
        $application = $projectsOnly ? null : syntheticApplication($pdo);
        $before = $projectsOnly ? $manifest['snapshot'] : snapshot($pdo, $tables);
        $stage = 'Laravel migration';
        migrateLocal($directory,$port,$password,$dataDirectory,$marker,$projectsOnly);
        echo "Applied pending migrations to the verified loopback rehearsal database.\n";
        $stage = 'post-migration verification';
        verifyLocal($pdo, LOCAL_DB, $port, $dataDirectory, $marker);
        verifyAfter($pdo,$manifest,$before,$application);
        file_put_contents("$directory/$completion", basename($dataDirectory).PHP_EOL);
    } catch (Throwable $failure) {
        echo "Rehearsal stopped during $stage.\n";
        throw $failure;
    } finally {
        if ($verified) {
            verifyLocal($maintenance, 'postgres', $port, $dataDirectory, $marker);
            unset($pdo, $maintenance);
            pg('pg_ctl', ['stop','-D',$dataDirectory,'-m','fast','-w','-t','30']);
            echo "Stopped the verified rehearsal cluster. The archive and private cluster directory were retained.\n";
        }
    }
}

if (realpath($_SERVER['SCRIPT_FILENAME'] ?? '') !== __FILE__) {
    return;
}

require 'web/vendor/autoload.php';
$mode = getenv('ASSOCMAP_4C3A_MODE') ?: '';
$directory = str_replace('\\', '/', getenv('ASSOCMAP_4C3A_DIRECTORY') ?: '');
try {
    requireThat(isPrivateBackupDirectory($directory), 'Use the guarded Phase 4C.3A PowerShell runner');
    if ($mode === 'Backup') {
        backup($directory);
    } elseif (in_array($mode, ['Rehearse', 'RehearseProjects', 'VerifyProjects'], true)) {
        rehearse($directory, $mode !== 'Rehearse', $mode === 'VerifyProjects');
    } else {
        throw new LogicException('Use the guarded Phase 4C.3A PowerShell runner');
    }
} catch (Throwable $failure) {
    $details = $failure instanceof LogicException ? $failure->getMessage() : get_class($failure);
    if ($failure instanceof PDOException) {
        $message = $failure->getMessage();
        foreach (['certificate','password authentication failed','timeout','could not connect','permission denied','snapshot'] as $category) {
            if (stripos($message, $category) !== false) {
                $details .= " ($category)";
                break;
            }
        }
        $details .= ' SQLSTATE '.$failure->getCode();
    }
    fwrite(STDOUT, "Stopped: $details\n");
    exit(1);
}
