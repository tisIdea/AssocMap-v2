[CmdletBinding()]
param([switch] $ValidateOnly)

Set-StrictMode -Version Latest
$ErrorActionPreference = 'Stop'
$PSNativeCommandUseErrorActionPreference = $false

$original = 'C:/AssocMapPg/phase1'
$root = 'C:/AssocMapPg/phase4b2-runs'
$runId = [guid]::NewGuid().ToString()
$marker = "assocmap-phase4b2-$runId"
$clone = "$root/$marker"
$evidence = "$root/evidence-$runId"
$web = [IO.Path]::GetFullPath((Join-Path $PSScriptRoot '../../web'))
$bin = 'C:/Program Files/PostgreSQL/18/bin'
$postgres = "$bin/postgres.exe"
$ctl = "$bin/pg_ctl.exe"
$robocopy = Join-Path ([Environment]::SystemDirectory) 'robocopy.exe'
$preferredPhp = 'C:\php8427\php.exe'
$db = 'assocmap_phase1_test'
$filter = '^Tests\\ProjectPhase2A\\ProjectPhase2ATest::test_independent_http_writer_race'
$datasets = @('stock-overdraw', 'stock-exact-balance', 'same-ready-unit', 'stock-versus-registration',
    'site-replay', 'inspection-replay', 'site-conflict', 'inspection-conflict', 'sale-versus-use', 'verification-replay')

function New-GuardSql([string] $Checks) {
    # psql substitutes variables in the SELECT before executing the generated PL/pgSQL block.
    @'
SELECT format(
    $command$DO $guard$ BEGIN RAISE EXCEPTION USING MESSAGE = %L; END; $guard$;$command$,
    'Phase 4B.2 guard failed: ' || string_agg(failure, '; ' ORDER BY failure)
)
FROM (VALUES
{0}
) AS checks(failure, passed)
WHERE passed IS DISTINCT FROM TRUE
HAVING count(*) > 0
\gexec
'@ -f $Checks
}

$identitySql = New-GuardSql @'
    ('unexpected PostgreSQL role', current_user = :'role' AND session_user = :'role'),
    ('unexpected database', current_database() = 'assocmap_phase1_test'),
    ('unexpected server address or port', host(inet_server_addr()) = '127.0.0.1' AND inet_server_port() = 55433),
    ('unexpected data directory', replace(current_setting('data_directory'), chr(92), '/') = :'directory'),
    ('unexpected cluster marker', current_setting('cluster_name') = :'marker'),
    ('unexpected PostgreSQL version', current_setting('server_version_num') = '180001'),
    ('server is in recovery', NOT pg_is_in_recovery())
'@
$snapshotSql = @'
SET LOCAL timezone = 'UTC';
SET LOCAL datestyle = 'ISO, YMD';
SET LOCAL bytea_output = 'hex';
SELECT 'system|' || system_identifier FROM pg_control_system();
SELECT 'privilege|' || pg_has_role('assocmap_phase1_test', 'pg_read_all_settings', 'MEMBER')
    || '|' || rolsuper FROM pg_roles WHERE rolname = 'assocmap_phase1_test';
SELECT 'ledger|' || count(*) || '|' || max(batch) FROM assocmap.migrations;
SELECT 'postgis|' || extversion FROM pg_extension WHERE extname = 'postgis';
SELECT format('SELECT %L || %I.ST_AsText(%I.ST_GeomFromText(%L))', 'geometry|', n.nspname, n.nspname, 'POINT(1 2)')
FROM pg_extension e JOIN pg_namespace n ON n.oid = e.extnamespace WHERE e.extname = 'postgis'
\gexec
SELECT format($query$
    SELECT %L || count(*) || '|' ||
        md5(coalesce(string_agg(row_digest, '' ORDER BY row_digest COLLATE "C"), ''))
    FROM (SELECT md5(to_jsonb(t)::text) AS row_digest FROM %I.%I AS t) AS rows
    $query$, 'table|' || c.relname || '|', n.nspname, c.relname)
FROM pg_class c JOIN pg_namespace n ON n.oid = c.relnamespace
WHERE n.nspname = 'assocmap' AND c.relkind IN ('r', 'p') ORDER BY c.relname COLLATE "C"
\gexec
'@
$startupSafetySql = New-GuardSql @'
    ('unexpected postgresql.conf path',
        replace(current_setting('config_file'), chr(92), '/') = :'directory' || '/postgresql.conf'),
    ('unexpected pg_hba.conf path',
        replace(current_setting('hba_file'), chr(92), '/') = :'directory' || '/pg_hba.conf'),
    ('unexpected pg_ident.conf path',
        replace(current_setting('ident_file'), chr(92), '/') = :'directory' || '/pg_ident.conf'),
    ('configuration errors or external configuration sources', NOT EXISTS (
        SELECT FROM pg_file_settings WHERE error IS NOT NULL
        OR replace(sourcefile, chr(92), '/') NOT IN
            (:'directory' || '/postgresql.conf', :'directory' || '/postgresql.auto.conf'))),
    ('external tablespaces exist', NOT EXISTS (SELECT FROM pg_tablespace WHERE pg_tablespace_location(oid) <> '')),
    ('replication slots exist', NOT EXISTS (SELECT FROM pg_replication_slots)),
    ('enabled subscriptions exist', NOT EXISTS (SELECT FROM pg_subscription WHERE subenabled)),
    ('prepared transactions exist', NOT EXISTS (SELECT FROM pg_prepared_xacts)),
    ('role or database preload overrides exist', NOT EXISTS (
        SELECT FROM pg_db_role_setting CROSS JOIN LATERAL unnest(setconfig) AS options(value)
        WHERE split_part(value, '=', 1) IN ('session_preload_libraries', 'local_preload_libraries'))),
    ('settings require a restart', NOT EXISTS (SELECT FROM pg_settings WHERE pending_restart)),
    ('a configuration file changed after PostgreSQL loaded its configuration', NOT EXISTS (
        SELECT FROM unnest(ARRAY['postgresql.conf', 'postgresql.auto.conf', 'pg_hba.conf', 'pg_ident.conf']) AS files(path)
        WHERE (pg_stat_file(path)).modification > pg_conf_load_time())),
    ('archive mode is enabled', current_setting('archive_mode') = 'off'),
    ('external archive, recovery, PID, or preload settings are configured', NOT EXISTS (
        SELECT FROM pg_settings WHERE name IN (
        'archive_library', 'archive_cleanup_command', 'restore_command',
        'recovery_end_command', 'primary_conninfo', 'primary_slot_name', 'external_pid_file',
        'shared_preload_libraries', 'session_preload_libraries', 'local_preload_libraries')
        AND setting <> '')),
    ('another client or unapproved backend is connected; close the client or let the workload finish', NOT EXISTS (
        SELECT FROM pg_stat_activity WHERE pid <> pg_backend_pid()
        AND (backend_type IS NULL OR backend_type NOT IN ('autovacuum launcher', 'autovacuum worker', 'background writer',
            'checkpointer', 'io worker', 'logical replication launcher', 'walwriter', 'archiver'))))
'@
$grantGuardSql = New-GuardSql @'
    ('clone system identifier differs from original',
        (SELECT system_identifier::text = :'system_id' FROM pg_control_system())),
    ('application role already has settings membership',
        NOT pg_has_role('assocmap_phase1_test', 'pg_read_all_settings', 'MEMBER')),
    ('application role is missing or is a superuser',
        EXISTS (SELECT FROM pg_roles WHERE rolname = 'assocmap_phase1_test' AND NOT rolsuper))
'@

function Assert-Directory([string] $Path) {
    $item = Get-Item -LiteralPath $Path -Force
    if ($item.FullName.Replace('\', '/') -cne $Path) { throw 'Unexpected canonical directory.' }
    while ($null -ne $item) {
        if ($item -isnot [IO.DirectoryInfo] -or ($item.Attributes -band [IO.FileAttributes]::ReparsePoint)) {
            throw 'Directory path contains a reparse point or is inaccessible.'
        }
        $item = $item.Parent
    }
}

function Get-TreeSize([string] $Path) {
    Assert-Directory $Path
    $pending = [Collections.Generic.Stack[string]]::new()
    $pending.Push($Path)
    $size = 0L
    while ($pending.Count) {
        foreach ($item in Get-ChildItem -LiteralPath ($pending.Pop()) -Force) {
            if ($item.Attributes -band [IO.FileAttributes]::ReparsePoint) { throw 'PostgreSQL tree contains a reparse point.' }
            if ($item.PSIsContainer) { $pending.Push($item.FullName) }
            else { $size += $item.Length }
        }
    }
    $size
}

function New-PrivateDirectory([string] $Path) {
    New-Item -ItemType Directory -Path $Path | Out-Null
    Assert-Directory $Path
    $acl = [Security.AccessControl.DirectorySecurity]::new()
    $acl.SetAccessRuleProtection($true, $false)
    $acl.SetOwner($ownerSid)
    $acl.AddAccessRule([Security.AccessControl.FileSystemAccessRule]::new(
        $ownerSid, 'FullControl', 'ContainerInherit,ObjectInherit', 'None', 'Allow'
    ))
    Set-Acl -LiteralPath $Path -AclObject $acl
}

function Get-ServerArguments([string] $Path, [switch] $IsClone) {
    '-D', $Path, '-h', '127.0.0.1', '-p', '55433'
    if ($IsClone) {
        '-c', "cluster_name=$marker", '-c', "data_directory=$Path",
        '-c', "config_file=$Path/postgresql.conf", '-c', "hba_file=$Path/pg_hba.conf",
        '-c', "ident_file=$Path/pg_ident.conf", '-c', 'ssl=off', '-c', 'logging_collector=off',
        '-c', 'archive_mode=off', '-c', 'external_pid_file=', '-c', 'shared_preload_libraries='
    }
}

function Get-Listeners {
    Get-NetTCPConnection -State Listen | Where-Object LocalPort -EQ 55433
}

function Assert-Postmaster([string] $Path, [switch] $IsClone, [switch] $Starting) {
    Assert-Directory $Path
    $lines = @(Get-Content -LiteralPath "$Path/postmaster.pid" -TotalCount 4)
    if ($lines.Count -ne 4 -or $lines[0] -notmatch '^[1-9]\d*$' -or
        $lines[1].Replace('\', '/') -cne $Path -or $lines[3] -cne '55433') { throw 'Unexpected PostgreSQL PID file.' }
    $serverPid = [int] $lines[0]
    $process = Get-CimInstance Win32_Process -Filter "ProcessId = $serverPid"
    if (-not $process -or -not $process.ExecutablePath -or -not $process.CommandLine -or
        $process.ExecutablePath.Replace('\', '/') -ine $postgres) { throw 'Unverified PostgreSQL executable.' }
    $owner = Invoke-CimMethod -InputObject $process -MethodName GetOwnerSid
    if ($owner.ReturnValue -ne 0 -or $owner.Sid -ne $ownerSid.Value) {
        throw 'Run from the Windows account that owns the disposable postmaster.'
    }
    $arguments = @([regex]::Matches($process.CommandLine, '"[^"]*"|\S+') | Select-Object -Skip 1 |
        ForEach-Object { $_.Value.Trim('"').Replace('\', '/') })
    $expected = @(Get-ServerArguments $Path -IsClone:$IsClone)
    if (($arguments -join '|') -cne ($expected -join '|')) { throw 'Unexpected postmaster startup arguments.' }
    if (-not $Starting) {
        $listeners = @(Get-Listeners)
        & $ctl status -D $Path *> $null
        if ($LASTEXITCODE -ne 0 -or $listeners.Count -ne 1 -or $listeners[0].OwningProcess -ne $serverPid -or
            $listeners[0].LocalAddress -cne '127.0.0.1') { throw 'pg_ctl and Windows could not confirm the same loopback postmaster.' }
    }
    $serverPid
}

function Assert-NoExternalFiles([string] $Path) {
    foreach ($file in 'postgresql.conf', 'postgresql.auto.conf', 'pg_hba.conf', 'pg_ident.conf') {
        if (Select-String -LiteralPath "$Path/$file" -Pattern "^\s*[""']?include(?:_if_exists|_dir)?\b" -Quiet) {
            throw 'PostgreSQL configuration contains an include directive.'
        }
    }
    foreach ($file in 'standby.signal', 'recovery.signal', 'backup_label', 'tablespace_map') {
        if (Test-Path -LiteralPath "$Path/$file") { throw 'Unexpected PostgreSQL recovery or backup state.' }
    }
}

function Resolve-PhasePhp([string[]] $Candidates) {
    $probe = @'
if (PHP_SAPI !== 'cli' || PHP_VERSION_ID < 80401 || PHP_VERSION_ID >= 90000) { exit(1); }
foreach ([
    'ctype', 'dom', 'fileinfo', 'filter', 'hash', 'iconv', 'json', 'libxml',
    'mbstring', 'openssl', 'pcre', 'phar', 'session', 'simplexml', 'tokenizer',
    'xml', 'xmlwriter', 'PDO', 'pdo_pgsql',
] as $extension) {
    if (!extension_loaded($extension)) { exit(1); }
}
if (!in_array('pgsql', PDO::getAvailableDrivers(), true) || !function_exists('proc_open')) { exit(1); }
echo PHP_VERSION_ID;
'@
    $fallback = $null
    foreach ($candidate in ($Candidates | Select-Object -Unique)) {
        if (-not (Test-Path -LiteralPath $candidate -PathType Leaf)) { continue }
        $version = & $candidate -r $probe 2>&1
        if ($LASTEXITCODE -ne 0 -or "$version" -cnotmatch '^\d{5}$') { continue }
        if ("$version" -ceq '80427') { return $candidate }
        if (-not $fallback) { $fallback = $candidate }
    }
    if ($fallback) { return $fallback }
    throw 'No compatible PHP CLI with the required extensions and PDO PostgreSQL driver was found.'
}

function Assert-Artisan {
    $output = & $php artisan db:show --env=disposable --no-ansi 2>&1
    if ($LASTEXITCODE -ne 0 -or "$output" -notmatch $db -or "$output" -notmatch '127\.0\.0\.1' -or
        "$output" -notmatch '55433' -or "$output" -match 'supabase') { throw 'Artisan target verification failed. Output withheld.' }
}

function Invoke-WithPsqlTimeouts([scriptblock] $Command) {
    $previous = [Environment]::GetEnvironmentVariable('PGOPTIONS', 'Process')
    try {
        $env:PGOPTIONS = '-c statement_timeout=60000 -c lock_timeout=5000'
        & $Command
    } finally {
        [Environment]::SetEnvironmentVariable('PGOPTIONS', $previous, 'Process')
    }
}

function Invoke-DbSql([string] $Stage, [string] $Path, [string] $Cluster, [string] $Sql, [switch] $Application) {
    $role = 'postgres'
    $prompt = '-W'
    if ($Application) {
        $role = $db
        $prompt = '-w'
        $env:PGPASSWORD = $env:DB_PASSWORD
    } else { Write-Host "$Stage - enter the local postgres password at the psql prompt." }
    try {
        $file = "$evidence/$Stage.sql"
        Set-Content -LiteralPath $file -Value $Sql -Encoding utf8NoBOM
        $arguments = @('-X', $prompt, '-qAt', '-v', 'ON_ERROR_STOP=1', '-v', 'VERBOSITY=terse',
            '-v', "directory=$Path", '-v', "marker=$Cluster", '-v', "role=$role", '-v', "system_id=$systemId",
            '-d', "host=127.0.0.1 port=55433 dbname=$db user=$role sslmode=disable connect_timeout=5", '-f', $file)
        Invoke-WithPsqlTimeouts {
            $rows = & "$bin/psql.exe" @arguments
            if ($LASTEXITCODE -ne 0) { throw "PostgreSQL $Stage failed." }
            $rows
        }
    } finally { Remove-Item Env:PGPASSWORD -ErrorAction SilentlyContinue }
}

function Get-Snapshot([string] $Stage, [string] $Path, [string] $Cluster) {
    $sql = @('BEGIN ISOLATION LEVEL REPEATABLE READ, READ ONLY;', $identitySql, $snapshotSql, $startupSafetySql, 'COMMIT;') -join [char]10
    $rows = @(Invoke-DbSql $Stage $Path $Cluster $sql)
    if (@($rows -cmatch '^table\|[a-z0-9_]+\|\d+\|[a-f0-9]{32}$').Count -ne 53 -or
        @($rows -cmatch '^system\|\d+$').Count -ne 1 -or
        $rows -cnotcontains 'ledger|46|6' -or $rows -cnotcontains 'privilege|false|false' -or
        $rows -cnotcontains 'geometry|POINT(1 2)' -or @($rows -cmatch '^postgis\|[0-9.]+$').Count -ne 1 -or
        @($rows -cmatch '^table\|migrations\|46\|[a-f0-9]{32}$').Count -ne 1 -or $rows.Count -ne 58) {
        throw "Unexpected table, ledger, role or PostGIS evidence at $Stage."
    }
    Set-Content -LiteralPath "$evidence/$Stage.txt" -Value $rows -Encoding utf8NoBOM
    $rows
}

function Assert-SameSnapshot([string[]] $Before, [string[]] $After) {
    if (($Before -join [char]10) -cne ($After -join [char]10)) { throw 'Database snapshots differ.' }
}

function Assert-Stopped([string] $Path) {
    Assert-Directory $Path
    if ((Test-Path -LiteralPath "$Path/postmaster.pid") -or @(Get-Listeners).Count) {
        throw 'Postmaster PID file or TCP listener is still present.'
    }
    $control = & "$bin/pg_controldata.exe" -D $Path 2>&1
    if ($LASTEXITCODE -ne 0 -or "$control" -notmatch 'Database cluster state:\s+shut down(?:\s|$)') {
        throw 'PostgreSQL control file does not confirm a clean shutdown.'
    }
}

function Start-Database([string] $Path, [switch] $IsClone) {
    Assert-Stopped $Path
    $launch = @{
        FilePath = $postgres
        ArgumentList = Get-ServerArguments $Path -IsClone:$IsClone
        WindowStyle = 'Hidden'
        PassThru = $true
        Environment = @{ DB_PASSWORD = $null; PGPASSWORD = $null; LC_ALL = $null }
    }
    Start-Process @launch
}

function Wait-Database([string] $Path, [Diagnostics.Process] $Process, [switch] $IsClone) {
    $deadline = [datetime]::UtcNow.AddSeconds(40)
    while ([datetime]::UtcNow -lt $deadline) {
        if ($Process.HasExited) { throw 'The new postmaster exited before verification.' }
        if ((Test-Path -LiteralPath "$Path/postmaster.pid") -and @(Get-Listeners).Count) {
            & "$bin/pg_isready.exe" -q -h 127.0.0.1 -p 55433 -t 2
            if ($LASTEXITCODE -eq 0) {
                if ((Assert-Postmaster $Path -IsClone:$IsClone) -ne $Process.Id) { throw 'The listener is not the launched postmaster.' }
                return
            }
        }
        Start-Sleep -Milliseconds 300
    }
    throw 'Timed out waiting for the launched postmaster.'
}

function Stop-Database([string] $Path) {
    & $ctl stop -D $Path -m smart -w -t 45 *> $null
    if ($LASTEXITCODE -ne 0) { throw 'Graceful PostgreSQL shutdown did not finish in time.' }
    Assert-Stopped $Path
}

function Get-RaceEvidence([object[]] $Lines, [int] $ExitCode) {
    $results = @{}
    $waits = @{}
    $prepared = @{}
    $diagnostics = @{}
    $active = $null
    $details = @{
        'PGOPTIONS' = 'Keep psql timeout options out of the test process.'
        'DB_URL' = 'Clear the database URL override.'
        'PGHOSTADDR' = 'Remove the PostgreSQL address override.'
        'PGSERVICE' = 'Remove the PostgreSQL service override.'
        'PGSERVICEFILE' = 'Remove the PostgreSQL service file override.'
        'PGSYSCONFDIR' = 'Remove the PostgreSQL system configuration override.'
        'process-timeout' = 'The PHP worker exceeded its process timeout.'
        'lock-timeout' = 'PostgreSQL timed out acquiring a lock.'
        'statement-cancelled' = 'PostgreSQL cancelled a statement.'
        'integrity-constraint' = 'PostgreSQL rejected a fixture or write under an integrity constraint.'
        'contention-timeout' = 'Both workers did not reach the expected association lock in time.'
        'worker-exited' = 'A worker exited before the coordinator observed both requests waiting.'
        'worker-response' = 'A worker did not return a complete status record.'
        'details-withheld' = 'Raw exception text withheld.'
    }
    foreach ($line in $Lines) {
        $text = [string] $line
        if ($text -cmatch '^Test (Preparation Started|Prepared|Passed|Failed|Errored|Skipped|Marked Incomplete) \(Tests\\ProjectPhase2A\\ProjectPhase2ATest::test_independent_http_writer_race#([a-z-]+)\)(?:$|:| )') {
            $status = $Matches[1]
            $name = $Matches[2]
            if ($name -cnotin $datasets) { continue }
            if ($status -ceq 'Preparation Started') { $active = $name }
            if ($status -ceq 'Prepared') { $prepared[$name] = $true }
            else { $results[$name] = $status }
        } elseif ($active -and $text -cmatch '^Observed both HTTP writers blocked on association lock: (\d+), (\d+) \(coordinator (\d+)\)\.$') {
            if (@(@($Matches[1], $Matches[2], $Matches[3]) | Sort-Object -Unique).Count -eq 3) { $waits[$active] = $text }
        } elseif ($active -and $text -cmatch '^phase4b2-diagnostic\|(coordinator|worker-(?:input|bootstrap|timeouts|fixture|dispatch|response))\|(AssertionFailedError|QueryException|ProcessTimedOutException|PDOException|JsonException|RuntimeException|TypeError|Throwable)\|([A-Za-z0-9_-]+)$') {
            $stage = $Matches[1]
            $class = $Matches[2]
            $detail = $Matches[3]
            if (-not $details.ContainsKey($detail)) { continue }
            if ($stage -ceq 'coordinator') {
                $stage = if ($prepared.ContainsKey($active)) { 'scenario' } else { 'setup' }
            }
            $diagnostics[$active] = @($diagnostics[$active] | Where-Object { $_ }) + "$stage | $class | $($details[$detail])"
        }
    }
    $report = @("PHPUnit process exit code: $ExitCode")
    foreach ($name in $datasets) {
        $status = if ($results.ContainsKey($name)) { $results[$name] } else { 'Unexecuted' }
        $overlap = if ($waits.ContainsKey($name)) { $waits[$name] } else { 'No verified overlap' }
        $report += "$name | $status | $overlap"
        if ($diagnostics.ContainsKey($name)) { $report += $diagnostics[$name] }
    }
    [pscustomobject]@{
        Lines = $report
        Complete = $ExitCode -eq 0 -and $waits.Count -eq 10 -and
            @($results.Values | Where-Object { $_ -ceq 'Passed' }).Count -eq 10
    }
}

function Wait-RaceWorkers {
    $worker = [regex]::Escape("$web/tests/ProjectPhase2A/http-writer-race-worker.php".Replace('\', '/'))
    $deadline = [datetime]::UtcNow.AddSeconds(40)
    do {
        $workers = @(Get-CimInstance Win32_Process -Filter "Name = 'php.exe'" |
            Where-Object {
                $_.CommandLine -and ($_.CommandLine.Replace('\', '/') -match $worker -or
                    $_.CommandLine -match 'phpunit.*test_independent_http_writer_race.*ProjectPhase2ATest\.php')
            })
        if (-not $workers.Count) { return }
        Start-Sleep -Milliseconds 500
    } while ([datetime]::UtcNow -lt $deadline)
    throw 'A race worker is still running.'
}

if ($ValidateOnly) {
    $fixtureChecks = "('true case', TRUE), ('false case', FALSE), ('null case', NULL::boolean)"
    $fixtureGuard = New-GuardSql $fixtureChecks
    foreach ($guard in @($identitySql, $startupSafetySql, $grantGuardSql, $fixtureGuard)) {
        if (-not $guard.Contains('RAISE EXCEPTION USING MESSAGE = %L') -or
            -not $guard.Contains('WHERE passed IS DISTINCT FROM TRUE') -or
            -not $guard.Contains('HAVING count(*) > 0') -or
            $guard -notmatch '\\gexec\s*$' -or $guard -match '1\s*/') {
            throw 'Offline SQL guard generation check failed.'
        }
    }
    if (-not $fixtureGuard.Contains($fixtureChecks) -or
        -not $startupSafetySql.Contains('another client or unapproved backend') -or
        -not $identitySql.Contains("current_setting('data_directory')") -or
        -not $grantGuardSql.Contains('pg_control_system()')) {
        throw 'Offline SQL guard predicate check failed.'
    }
    Write-Output 'Offline SQL guard generation checks passed.'

    $phpProbe = Resolve-PhasePhp @('C:\xampp\php\php.exe', $preferredPhp)
    if ($phpProbe -isnot [string] -or $phpProbe -cne $preferredPhp) {
        throw 'Offline multiple-PHP resolution check failed.'
    }
    Write-Output "Offline PHP resolution check passed: $phpProbe"

    $environmentProbe = @'
<?php
require 'vendor/autoload.php';
use Symfony\Component\Process\Process;
use Tests\ProjectPhase2A\ProjectHttpWriterRace;
use Tests\Support\TestEnvironmentGuard;

try {
    TestEnvironmentGuard::assertProcessIsSafe();
} catch (RuntimeException $error) {
    if ($error->getMessage() !== 'Unsafe test setting: PGOPTIONS. Use the isolated PHPUnit configuration.') {
        exit(1);
    }
    echo 'PGOPTIONS rejected', PHP_EOL;
    exit(0);
}
if (getenv('PGOPTIONS') !== false) {
    exit(2);
}
$worker = new Process([PHP_BINARY, '-r', 'require "vendor/autoload.php"; Tests\Support\TestEnvironmentGuard::assertProcessIsSafe(); exit(getenv("PGOPTIONS") === false ? 0 : 1);']);
if ($worker->run() !== 0) {
    exit(3);
}
echo ProjectHttpWriterRace::diagnostic('worker-dispatch', new RuntimeException('synthetic-password=unprintable'));
'@
    Push-Location -LiteralPath $web
    try {
        $blocked = Invoke-WithPsqlTimeouts { $environmentProbe | & $phpProbe }
        if ($LASTEXITCODE -ne 0 -or $blocked -cne 'PGOPTIONS rejected') {
            throw 'Offline environment guard did not reject the psql-only timeout options.'
        }
        $compatible = $environmentProbe | & $phpProbe
        if ($LASTEXITCODE -ne 0 -or $compatible -cne 'phase4b2-diagnostic|worker-dispatch|RuntimeException|details-withheld') {
            throw 'Offline test process or worker environment compatibility check failed.'
        }
    } finally { Pop-Location }
    Write-Output 'Offline process and worker guard checks passed.'

    $sample = foreach ($name in $datasets) {
        "Test Preparation Started (Tests\ProjectPhase2A\ProjectPhase2ATest::test_independent_http_writer_race#$name)"
        'Observed both HTTP writers blocked on association lock: 10, 11 (coordinator 12).'
        "Test Passed (Tests\ProjectPhase2A\ProjectPhase2ATest::test_independent_http_writer_race#$name)"
    }
    $sample += 'Sensitive diagnostic to discard'
    $result = Get-RaceEvidence $sample 0
    if (-not $result.Complete -or ($result.Lines -join ' ') -match 'Sensitive' -or
        (Get-RaceEvidence $sample 1).Complete -or (Get-RaceEvidence $sample[0..8] 0).Complete -or
        (Get-RaceEvidence ($sample -replace 'coordinator 12', 'coordinator 10') 0).Complete) {
        throw 'Offline evidence parser check failed.'
    }
    $failures = @(
        'Test Preparation Started (Tests\ProjectPhase2A\ProjectPhase2ATest::test_independent_http_writer_race#stock-overdraw)'
        'Test Errored (Tests\ProjectPhase2A\ProjectPhase2ATest::test_independent_http_writer_race#stock-overdraw)'
        'Raw credential=unprintable'
        'phase4b2-diagnostic|coordinator|RuntimeException|PGOPTIONS'
        'phase4b2-diagnostic|coordinator|RuntimeException|unprintable'
        'Test Preparation Started (Tests\ProjectPhase2A\ProjectPhase2ATest::test_independent_http_writer_race#stock-exact-balance)'
        'Test Prepared (Tests\ProjectPhase2A\ProjectPhase2ATest::test_independent_http_writer_race#stock-exact-balance)'
        $compatible
        'Test Failed (Tests\ProjectPhase2A\ProjectPhase2ATest::test_independent_http_writer_race#stock-exact-balance)'
    )
    $failureEvidence = Get-RaceEvidence $failures 2
    $report = $failureEvidence.Lines -join [char]10
    if ($failureEvidence.Complete -or $report -match 'unprintable|credential=' -or
        $report -notmatch 'stock-overdraw \| Errored' -or $report -notmatch 'stock-exact-balance \| Failed' -or
        $report -notmatch 'setup \| RuntimeException \| Keep psql timeout' -or
        $report -notmatch 'worker-dispatch \| RuntimeException \| Raw exception text withheld') {
        throw 'Offline failed-dataset reporting or diagnostic redaction check failed.'
    }
    Write-Output 'Offline evidence parser checks passed. No database operation ran.'
    return
}

if ($PSVersionTable.PSVersion -lt [version] '7.4' -or -not $IsWindows) { throw 'Run in PowerShell 7.4 or newer on Windows.' }
$ownerSid = [Security.Principal.WindowsIdentity]::GetCurrent().User
$phpCandidates = @($preferredPhp) + @(Get-Command php.exe -CommandType Application -All -ErrorAction SilentlyContinue |
    ForEach-Object Source)
$php = Resolve-PhasePhp $phpCandidates
if (-not (Test-Path -LiteralPath $robocopy -PathType Leaf)) { throw 'Windows Robocopy is unavailable.' }
Write-Host "PHP CLI: $php"
$systemId = ''
$originalStopIssued = $false
$cloneProcess = $null
$cloneVerified = $false
$cloneStopped = $false
$originalPreserved = $false
$racesStarted = $false
$allRacesPassed = $false
$cloneDisposed = $false
$evidenceCreated = $false
$baseline = @()
$failure = @()

Push-Location -LiteralPath $web
try {
    if ((Test-Path -LiteralPath 'bootstrap/cache/config.php') -or $env:APP_CONFIG_CACHE) { throw 'Cached Laravel configuration is unsafe.' }
    Get-ChildItem Env: | Where-Object Name -Match '^(DB_|PG|ASSOCMAP_PHASE4B2_)' | ForEach-Object {
        [Environment]::SetEnvironmentVariable($_.Name, $null, 'Process')
    }
    foreach ($line in Get-Content -LiteralPath '.env.disposable') {
        if ($line -match '^(DB_\w+)=(.*)$') {
            $name = $Matches[1]
            $value = $Matches[2].Trim().Trim('"').Trim("'")
            if ($value -match 'supabase') { throw 'Unexpected remote database setting.' }
            [Environment]::SetEnvironmentVariable($name, $value, 'Process')
        }
    }
    $env:DB_URL = ''
    $env:DB_SSLMODE = 'disable'
    $env:PGSSLMODE = 'disable'
    $env:PGCLIENTENCODING = 'UTF8'
    $env:PGCONNECT_TIMEOUT = '5'
    $env:LC_ALL = 'C'
    if ("$env:DB_CONNECTION/$env:DB_HOST/$env:DB_PORT/$env:DB_DATABASE/$env:DB_USERNAME" -cne
        'pgsql/127.0.0.1/55433/assocmap_phase1_test/assocmap_phase1_test') { throw 'Unexpected Laravel database target.' }
    Assert-Artisan
    $serverPid = Assert-Postmaster $original
    $size = Get-TreeSize $original
    Assert-NoExternalFiles $original
    if ([IO.DriveInfo]::new('C').AvailableFreeSpace -lt ($size * 2 + 1GB)) { throw 'Insufficient disk headroom.' }

    Assert-Directory 'C:/AssocMapPg'
    if (-not (Test-Path -LiteralPath $root)) { New-Item -ItemType Directory -Path $root | Out-Null }
    Assert-Directory $root
    New-PrivateDirectory $evidence
    $evidenceCreated = $true
    Write-Host "Run evidence: $evidence"
    $baseline = @(Get-Snapshot 'original-before' $original '')
    $systemId = @($baseline -cmatch '^system\|\d+$')[0].Split('|')[1]
    if ((Assert-Postmaster $original) -ne $serverPid) { throw 'Original postmaster changed during preflight.' }

    $originalStopIssued = $true
    Stop-Database $original
    $null = Get-TreeSize $original
    Assert-NoExternalFiles $original
    New-PrivateDirectory $clone
    & $robocopy $original $clone /E /COPY:DAT /DCOPY:DAT /XJ /SL /R:0 /W:0 /NFL /NDL /NJH /NJS /NP *> $null
    if ($LASTEXITCODE -ne 1) { throw 'Unexpected result from the clean, empty-destination PostgreSQL copy.' }
    Set-Content -LiteralPath "$clone/.assocmap-phase4b2-owner" -Value $marker -NoNewline -Encoding ascii
    $null = Get-TreeSize $clone
    Assert-NoExternalFiles $clone
    $cloneProcess = Start-Database $clone -IsClone
    Wait-Database $clone $cloneProcess -IsClone
    $cloneBefore = @(Get-Snapshot 'clone-before' $clone $marker)
    $cloneVerified = $true
    Assert-SameSnapshot $baseline $cloneBefore

    $null = Invoke-DbSql 'clone-grant' $clone $marker (@('BEGIN;', $identitySql, $grantGuardSql,
        'GRANT pg_read_all_settings TO assocmap_phase1_test;', 'COMMIT;') -join [char]10)
    $check = @('BEGIN READ ONLY;', $identitySql,
        "SELECT 'clone-app|' || pg_has_role(current_user, 'pg_read_all_settings', 'MEMBER');", 'COMMIT;') -join [char]10
    if ((Invoke-DbSql 'clone-app-before' $clone $marker $check -Application) -cne 'clone-app|true') { throw 'Clone application identity or permission failed.' }
    Assert-Artisan

    $env:ASSOCMAP_PHASE4B2_RUN_ID = $runId
    $env:ASSOCMAP_PHASE4B2_CLONE_DIRECTORY = $clone
    $env:DB_TEST_DATABASE_NAME = $db
    $env:ASSOCMAP_COMMIT_STOCK_RACE_FIXTURES = '0'
    $env:LARAVEL_STORAGE_PATH = "$clone/.assocmap-race-storage"
    foreach ($path in 'framework/cache', 'framework/sessions', 'framework/views', 'logs') {
        New-Item -ItemType Directory -Path "$env:LARAVEL_STORAGE_PATH/$path" | Out-Null
    }
    $null = & $php -r 'require "vendor/autoload.php"; $app = require "bootstrap/app.php"; exit($app->storagePath() === getenv("LARAVEL_STORAGE_PATH") ? 0 : 1);' 2>&1
    if ($LASTEXITCODE -ne 0) { throw 'Laravel did not resolve its isolated race storage path.' }
    $env:ASSOCMAP_PHASE4B2_COMMIT_CLONE = '1'
    $racesStarted = $true
    $testArgs = @('-d', 'log_errors=0', 'vendor/bin/phpunit', '--no-configuration', '--bootstrap', 'vendor/autoload.php',
        '--do-not-cache-result', '--debug', '--colors=never', '--fail-on-risky', '--fail-on-skipped',
        '--filter', $filter, 'tests/ProjectPhase2A/ProjectPhase2ATest.php')
    $output = & $php @testArgs 2>&1
    $result = Get-RaceEvidence $output $LASTEXITCODE
    $output = $null
    Set-Content -LiteralPath "$evidence/races.txt" -Value $result.Lines -Encoding utf8NoBOM
    $result.Lines
    if (-not $result.Complete) { throw 'Ten passing datasets with distinct PIDs and verified overlap were not recorded.' }
    $allRacesPassed = $true
} catch {
    $failure += "Execution: $($_.Exception.Message)"
} finally {
    Remove-Item Env:ASSOCMAP_PHASE4B2_COMMIT_CLONE -ErrorAction SilentlyContinue
    if ($null -ne $cloneProcess) {
        try {
            if ($racesStarted) { Wait-RaceWorkers }
            if (-not $cloneProcess.HasExited) {
                if ((Assert-Postmaster $clone -IsClone -Starting) -ne $cloneProcess.Id) { throw 'Unverified clone PID.' }
                if ($racesStarted) {
                    $idle = @('BEGIN READ ONLY;', $identitySql,
                        "SELECT count(*) FROM pg_stat_activity WHERE pid <> pg_backend_pid() AND backend_type = 'client backend';",
                        'COMMIT;') -join [char]10
                    try {
                        if ((Invoke-DbSql 'clone-app-idle' $clone $marker $idle -Application) -cne '0') {
                            throw 'Clone client sessions are still present.'
                        }
                    } catch { $failure += "Clone connection check: $($_.Exception.Message)" }
                }
                Stop-Database $clone
            }
            Assert-Stopped $clone
            $cloneStopped = $true
        } catch { $failure += "Clone shutdown: $($_.Exception.Message)" }
    }

    if ($originalStopIssued) {
        try {
            if ($racesStarted) { Wait-RaceWorkers }
            if ($null -ne $cloneProcess -and -not $cloneStopped -and -not $cloneProcess.WaitForExit(45000)) {
                throw 'The clone process is still running. The original cannot reclaim port 55433.'
            }
            $deadline = [datetime]::UtcNow.AddSeconds(45)
            while ((Test-Path -LiteralPath "$original/postmaster.pid") -and [datetime]::UtcNow -lt $deadline) {
                Start-Sleep -Milliseconds 500
            }
            $restored = Start-Database $original
            Wait-Database $original $restored
            Remove-Item Env:LARAVEL_STORAGE_PATH -ErrorAction SilentlyContinue
            Assert-Artisan
            $after = @(Get-Snapshot 'original-after' $original '')
            Assert-SameSnapshot $baseline $after
            $originalPreserved = $true
            Write-Host 'Original restored. All 53 table digests, 46 ledger rows and original role permissions match.'
        } catch { $failure += "Original restoration: $($_.Exception.Message)" }
    }

    if ($cloneVerified -and $cloneStopped -and $originalPreserved) {
        try {
            Assert-Directory $clone
            if ($clone -cne "$root/assocmap-phase4b2-$runId" -or (Test-Path -LiteralPath "$clone/postmaster.pid") -or
                (Get-Content -LiteralPath "$clone/.assocmap-phase4b2-owner" -Raw) -cne $marker) { throw 'The stopped clone does not match this run.' }
            $null = Get-TreeSize $clone
            if ((Assert-Postmaster $original) -ne $restored.Id) { throw 'Original postmaster changed before clone disposal.' }
            Remove-Item -LiteralPath $clone -Recurse -Force
            $cloneDisposed = $true
            Write-Host 'Verified stopped clone disposed.'
        } catch { $failure += "Clone disposal: $($_.Exception.Message)" }
    }
    Pop-Location
}

if ($evidenceCreated) {
    @(
        "Run ID: $runId"
        "Ten races passed with contention: $allRacesPassed"
        "Original shutdown requested: $originalStopIssued"
        "Original restored and preservation verified: $originalPreserved"
        "Verified clone disposed: $cloneDisposed"
        "Lifecycle errors: $($failure.Count)"
    ) | Set-Content -LiteralPath "$evidence/lifecycle.txt" -Encoding utf8NoBOM
}
if (Test-Path -LiteralPath $clone) { Write-Warning "Clone directory preserved: $clone" }
if ($failure.Count) { throw ($failure -join [char]10) }
Write-Host "Phase 4B.2 lifecycle complete. Redacted evidence: $evidence"
