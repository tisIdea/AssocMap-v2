#requires -Version 7.4
# Rehearse a fresh application archive in a new loopback cluster only.
[CmdletBinding()]
param(
    [Parameter(Mandatory)][string]$Directory,
    [Parameter(Mandatory)][string]$ArchiveHash,
    [Parameter(Mandatory)][string[]]$ProviderColumns,
    [Parameter(Mandatory)][string[]]$Ledger,
    [Parameter(Mandatory)][string[]]$Business,
    [Parameter(Mandatory)][string]$LedgerSequence
)

$ErrorActionPreference = 'Stop'
$PSNativeCommandUseErrorActionPreference = $true
$bin = 'C:\Program Files\PostgreSQL\17\bin'
$dir = (Resolve-Path -LiteralPath $Directory).Path
$archive = Join-Path $dir 'before.dump'
$work = (New-Item -ItemType Directory -Path (Join-Path $dir 'restore-only')).FullName
$data = Join-Path $work 'cluster'
$raw = Join-Path $work 'pre-data.sql'
$clean = Join-Path $work 'portable.sql'
$rest = Join-Path $work 'remaining.sql'
$pwFile = Join-Path $work 'init.pw'
$proof = Join-Path $work 'identity.sql'
$password = $null
$started = $false
$sslMode = $env:PGSSLMODE

function Assert-RecoveryArchive {
    if ($ArchiveHash -notmatch '^[a-f0-9]{64}$' -or
        (Get-FileHash -Algorithm SHA256 -LiteralPath $archive).Hash -ne $ArchiveHash) {
        throw 'Archive hash mismatch. Stop and preserve the original.'
    }
}

function Write-PortablePreData {
    $remaining = [Collections.Generic.HashSet[string]]::new([StringComparer]::Ordinal)
    foreach ($name in $ProviderColumns) {
        if ($name -cnotmatch '^[a-z_][a-z0-9_]*\|[a-z_][a-z0-9_]*$' -or !$remaining.Add($name)) {
            throw 'Unexpected or duplicate provider column in the source inventory.'
        }
    }
    if ($remaining.Count -ne 734) { throw 'Expected the reviewed 734 Phase 7E provider columns.' }

    # Match only standalone options in schema SQL. Never parse COPY rows or change the dump.
    $pattern = '(?m)^ALTER TABLE (?:ONLY )?(?:"assocmap"|assocmap)\.(?<t>"?[a-z_][a-z0-9_]*"?) ALTER COLUMN (?<c>"?[a-z_][a-z0-9_]*"?) SET \([ \t]*pg_attver[ \t]*=[ \t]*(?:[0-9]+|''[0-9]+'')[ \t]*\);[ \t]*(?=\r?$)'
    $utf8 = [Text.UTF8Encoding]::new($false, $true)
    $sql = [IO.File]::ReadAllText($raw, $utf8)
    $portable = [regex]::Replace($sql, $pattern, [Text.RegularExpressions.MatchEvaluator]{
        param($match)
        $table = $match.Groups['t'].Value
        $column = $match.Groups['c'].Value
        foreach ($part in $table,$column) {
            if ($part.StartsWith('"') -ne $part.EndsWith('"')) { throw 'Malformed quoted identifier.' }
        }
        $key = $table.Trim('"') + '|' + $column.Trim('"')
        if (!$remaining.Remove($key)) { throw 'Unexpected or repeated pg_attver statement.' }
        return ''
    })
    if ($remaining.Count -or $portable -match 'pg_attver') {
        throw 'Missing or unsupported pg_attver statements. Review the private archive before continuing.'
    }
    [IO.File]::WriteAllText($clean, $portable, $utf8)
}

function Assert-RestoredRows($Expected, $Observed, $Label) {
    if (!$Expected -or !$Observed -or (Compare-Object -CaseSensitive $Expected $Observed)) {
        throw "Restored $Label differ from the source."
    }
}

try {
    if (Get-ChildItem Env: | Where-Object Name -Match '^PG(?!SSLMODE$|SSLROOTCERT$|CONNECT_TIMEOUT$)') {
        throw 'Unexpected inherited PostgreSQL settings. Use a clean owner window.'
    }
    Assert-RecoveryArchive
    $extract = @('--exit-on-error','--no-owner','--no-privileges')
    & "$bin\pg_restore.exe" @extract --section=pre-data "--file=$raw" $archive
    Write-PortablePreData
    & "$bin\pg_restore.exe" @extract --section=data --section=post-data "--file=$rest" $archive
    Assert-RecoveryArchive

    $port = Get-Random -Minimum 49152 -Maximum 65000
    if (Get-NetTCPConnection -LocalPort $port -ErrorAction SilentlyContinue) { throw 'Recovery port in use.' }
    $localPg = @('-X','-w','-qAt','-h','127.0.0.1','-p',"$port",'-U','postgres','-d','postgres',
        '-v','ON_ERROR_STOP=1','-v','VERBOSITY=terse','-v','expected_database=postgres','-v','expected_role=postgres')
    $env:PGSSLMODE = 'disable'
    $password = [Convert]::ToHexString([Security.Cryptography.RandomNumberGenerator]::GetBytes(32))
    [IO.File]::WriteAllText($pwFile, $password)
    & "$bin\initdb.exe" -D $data -U postgres "--pwfile=$pwFile" -A scram-sha-256 -E UTF8 --locale=C
    Remove-Item -LiteralPath $pwFile
    $control = & "$bin\pg_controldata.exe" -D $data
    $ids = @($control | Where-Object { $_ -match ':\s+\d{18,20}\s*$' })
    if ($ids.Count -ne 1) { throw 'Unable to identify the new cluster.' }
    $cluster = ($ids[0] -split ':')[-1].Trim()
    & "$bin\pg_ctl.exe" -D $data -l "$work\restore.log" -o "-h 127.0.0.1 -p $port" -w start
    $started = $true
    $env:PGPASSWORD = $password

    # Verify the actual target in the same connection and transaction that replays the dump.
    @'
SELECT current_database() = 'postgres' AND current_user = 'postgres' AND session_user = current_user
    AND host(inet_server_addr()) = '127.0.0.1' AND inet_server_port() = :'port'::integer
    AND lower(replace(current_setting('data_directory'),chr(92),'/')) = lower(:'directory')
    AND system_identifier::text = :'cluster' AND to_regnamespace('assocmap') IS NULL
    AS correct_target FROM pg_control_system() \gset
\if :correct_target
\else
    \warn Recovery identity or empty target check failed
    SELECT 1 / 0;
\endif
CREATE SCHEMA extensions;
CREATE EXTENSION btree_gist WITH SCHEMA extensions;
CREATE EXTENSION postgis WITH SCHEMA extensions;
'@ | Set-Content -LiteralPath $proof -Encoding utf8NoBOM
    & "$bin\psql.exe" @localPg -v "directory=$($data.Replace('\','/'))" -v "cluster=$cluster" -v "port=$port" `
        --single-transaction -f $proof -f $clean -f $rest | Out-Null

    $rows = @(& "$bin\psql.exe" @localPg -c 'SELECT id,migration,batch FROM assocmap.migrations ORDER BY id')
    Assert-RestoredRows $Ledger $rows 'migration entries'
    $seq = & "$bin\psql.exe" @localPg -c 'SELECT last_value,is_called FROM assocmap.migrations_id_seq'
    if ($seq -cne $LedgerSequence) { throw 'Restored ledger sequence differs.' }
    $rows = @(& "$bin\psql.exe" @localPg -f "$PSScriptRoot\compare-business.sql")
    Assert-RestoredRows $Business $rows 'table digests or sequence states'
    $catalog = & "$bin\psql.exe" @localPg -c 'BEGIN READ ONLY' -c 'SET LOCAL search_path = pg_catalog, pg_temp' `
        -f "$PSScriptRoot\catalog.sql" -c 'ROLLBACK'
    # PostgreSQL reparses casts and boolean expressions on replay. This hash is for restored copies only.
    if ($catalog -cne 'catalog_checksum|c26ca93ebde31a227d78468211620586659404a4ee5f69d068cb4542418b1b15|migration_names_checksum|7f22b1e79e63bd657ecf7d8602f6b6405522961a33dc793974c503c11f13f602') {
        throw 'Restored catalog or migration names differ from the rehearsed Phase 7E restore.'
    }
    $state = & "$bin\psql.exe" @localPg -c "SELECT count(*),count(*) FILTER (WHERE relrowsecurity),count(*) FILTER (WHERE relforcerowsecurity) FROM pg_class WHERE relnamespace='assocmap'::regnamespace AND relkind='r'"
    if ($state -cne '59|49|0') { throw 'Restored RLS inventory differs.' }
    & "$bin\psql.exe" @localPg -f "$PSScriptRoot\inspect.sql"
    Assert-RecoveryArchive
} finally {
    $env:PGSSLMODE = $sslMode
    if ($password) { Remove-Item Env:PGPASSWORD -ErrorAction SilentlyContinue }
    try {
        if ($started) { & "$bin\pg_ctl.exe" -D $data -m fast -w stop }
    } finally {
        foreach ($item in $raw,$clean,$rest,$proof,$pwFile) {
            if (Test-Path -LiteralPath $item -PathType Leaf) { Remove-Item -LiteralPath $item }
        }
    }
}
Write-Host 'Restore verified and stopped. The original archive is unchanged.'
