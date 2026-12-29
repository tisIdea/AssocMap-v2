#requires -Version 7.4
# Dot-source in a clean PowerShell window to retain the comparison inputs for the owner.
if ($MyInvocation.InvocationName -ne '.') { throw 'Start with dot and space as shown in the Phase 7G owner guide.' }
$ErrorActionPreference = 'Stop'
$PSNativeCommandUseErrorActionPreference = $true
$phase7gReady = $false
if (Get-ChildItem Env: | Where-Object Name -Match '^PG|^RAILWAY_|^DB_|^APP_|^ASSOCMAP_OWNER_DIR$') {
    throw 'Use a new clean PowerShell 7 window.'
}
Set-Location -LiteralPath (Resolve-Path -LiteralPath "$PSScriptRoot\..\..").Path
$bin = 'C:\Program Files\PostgreSQL\17\bin'
$psql = Join-Path $bin 'psql.exe'
foreach ($tool in 'psql','pg_dump','pg_restore','initdb','pg_ctl','pg_controldata') {
    if (!(Test-Path -LiteralPath "$bin\$tool.exe" -PathType Leaf)) { throw "Missing PostgreSQL 17 tool $tool" }
}
$all = @(Get-ChildItem -LiteralPath database/migrations -Filter '*.php' -File | Select-Object -ExpandProperty BaseName | Sort-Object)
$pending = @('2026_12_18_000005_restore_sqlite_membership_sex_validation','2026_12_29_000001_create_audit_logs_table')
$base = @($all | Where-Object { $_ -notin $pending })
if ($all.Count -ne 64 -or $base.Count -ne 62) { throw 'Source migration drift' }

$endpoint = (Read-Host 'Approved Development session pooler hostname').Trim()
$ref = (Read-Host 'Approved Development project reference').Trim()
if ($endpoint -cnotmatch '^[a-z0-9-]+\.pooler\.supabase\.com$' -or $ref -cnotmatch '^[a-z0-9]{20}$') {
    throw 'Unexpected Development endpoint or reference.'
}
$ca = (Resolve-Path -LiteralPath (Read-Host 'Trusted CA file path')).Path
$pin = (Read-Host 'Independent CA SHA256').Trim()
if ((Get-FileHash -LiteralPath $ca -Algorithm SHA256).Hash -ne $pin) { throw 'Untrusted CA' }
$env:PGSSLMODE = 'verify-full'
$env:PGSSLROOTCERT = $ca
$env:PGCONNECT_TIMEOUT = '15'
$pg = @('-X','-W','-P','pager=off','-h',$endpoint,'-p','5432','-d','postgres','-v','ON_ERROR_STOP=1','-v','expected_database=postgres')
$owner = @('-U',"postgres.$ref",'-v','expected_role=postgres')
$policy = @('-v',"supabase_development_ref=$ref",'-v','runtime_queue=assocmap_supabase_dev','-v','runtime_cache_prefix=assocmap_supabase_dev_','-v','training_writes=false')
$names = 'SELECT migration FROM assocmap.migrations ORDER BY migration'
$ledgerSql = 'SELECT id,migration,batch FROM assocmap.migrations ORDER BY id'
function Assert-SameInventory($Expected,$Observed) {
    if (!$Expected -or !$Observed -or (Compare-Object -CaseSensitive $Expected $Observed)) {
        throw 'Inventory differs. Stop for review.'
    }
}

function Show-DevelopmentInventory {
    & $psql @pg @owner -f database/runtime/preflight-hosted.sql -f database/runtime/inspect.sql -c $counts
}

function Assert-Phase7GReady {
    if (!$phase7gReady -or $env:PGSSLMODE -ne 'verify-full' -or $env:PGSSLROOTCERT -ne $ca -or
        (Get-FileHash -LiteralPath $ca).Hash -ne $pin -or (Get-FileHash -LiteralPath $archive).Hash -ne $hash) {
        throw 'No verified recovery point or the archive or TLS settings changed.'
    }
    $now = @(& $psql @pg @owner -qAt -f database/runtime/phase7g-source.sql)
    Assert-SameInventory $snapshot $now
    $current = @(Get-ChildItem -LiteralPath database/migrations -Filter '*.php' -File | Select-Object -ExpandProperty BaseName)
    Assert-SameInventory $all $current
    Write-Host 'Verified archive, unchanged source names, ledger, catalog, triggers, table digests and sequences.'
}

$counts = "
SELECT
 (SELECT count(*) FROM pg_attribute a JOIN pg_class c ON a.attrelid=c.oid WHERE c.relnamespace='assocmap'::regnamespace AND c.relkind='r' AND a.attnum>0 AND NOT a.attisdropped) AS columns,
 (SELECT count(*) FROM pg_constraint WHERE connamespace='assocmap'::regnamespace) AS constraints,
 (SELECT count(*) FROM pg_constraint WHERE connamespace='assocmap'::regnamespace AND contype='f') AS foreign_keys,
 (SELECT count(*) FROM pg_indexes WHERE schemaname='assocmap') AS indexes,
 (SELECT count(*) FROM pg_trigger t JOIN pg_class c ON c.oid=t.tgrelid WHERE c.relnamespace='assocmap'::regnamespace AND NOT t.tgisinternal) AS app_triggers,
 (SELECT count(*) FROM assocmap.jobs) AS jobs,
 (SELECT count(*) FROM assocmap.jobs WHERE reserved_at IS NOT NULL) AS reserved_jobs"
Show-DevelopmentInventory
$snapshot = @(& $psql @pg @owner -qAt -f database/runtime/phase7g-source.sql)
$original = @($snapshot -cmatch '^ledger\|' -creplace '^ledger\|','')
$installed = @($original | ForEach-Object { $_.Split('|')[1] })
$providerColumns = @($snapshot -cmatch '^option\|' -creplace '^option\|','')
$ledgerState = @($snapshot -cmatch '^ledger-sequence\|' -creplace '^ledger-sequence\|','')
$prior = @($snapshot -cmatch '^[a-z_][a-z0-9_]*\|[0-9]+\|([a-f0-9]{32}|t|f)$')
Assert-SameInventory $base $installed
if ($providerColumns.Count -ne 734 -or $prior.Count -ne 66 -or $ledgerState.Count -ne 1) {
    throw 'Incomplete column, table or sequence inventory.'
}
Write-Host 'Pending migrations'
Compare-Object -CaseSensitive $installed $all | Format-Table | Out-Host
if ((Read-Host 'After reviewing the target, TLS, inventory and write freeze, type BACKUP to continue') -cne 'BACKUP') {
    throw 'Stopped before backup.'
}

$vault = (Resolve-Path -LiteralPath (Read-Host 'Existing encrypted owner-only backup directory outside the checkout')).Path
$repo = (Resolve-Path -LiteralPath '..').Path
if ($vault.StartsWith($repo,[StringComparison]::OrdinalIgnoreCase) -or
    (Get-Item -LiteralPath $vault).Attributes.HasFlag([IO.FileAttributes]::ReparsePoint)) {
    throw 'Choose an external private directory without a junction.'
}
$dir = (New-Item -ItemType Directory -Path (Join-Path $vault ('7g-'+[guid]::NewGuid().ToString('N')))).FullName
$archive = Join-Path $dir 'before.dump'
& "$bin\pg_dump.exe" -W -h $endpoint -p 5432 -U "postgres.$ref" -d postgres -Fc --schema=assocmap "--file=$archive"
$hash = (Get-FileHash -LiteralPath $archive -Algorithm SHA256).Hash
$hash | Set-Content -LiteralPath "$archive.sha256"
$snapshot | Set-Content -LiteralPath "$dir\source-inventory.txt"
& "$bin\pg_restore.exe" --list $archive | Set-Content -LiteralPath "$dir\contents.txt"
if (!(Select-String -LiteralPath "$dir\contents.txt" -SimpleMatch 'TABLE DATA assocmap migrations')) { throw 'Incomplete archive' }
$restore = @{
    Directory = $dir
    ArchiveHash = $hash
    ProviderColumns = $providerColumns
    Ledger = $original
    LedgerSequence = $ledgerState[0]
    Business = $prior
}
& "$PSScriptRoot\Test-Phase7GRestore.ps1" @restore
$phase7gReady = $true
Write-Host "Verified private backup in $dir"
Write-Host 'Keep this window open. Follow Section 3 of docs/phase-7g-owner.md. No migration has been run.'
