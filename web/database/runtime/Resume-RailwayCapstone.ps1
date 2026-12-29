#requires -Version 7.4
# Dot-source in a new owner shell. This only restores inputs for the read-only review.
if ($MyInvocation.InvocationName -ne '.') { throw 'Dot-source this script in a fresh PowerShell window.' }
$ErrorActionPreference = 'Stop'
$PSNativeCommandUseErrorActionPreference = $true
$phase7gReady = $false
if (Get-ChildItem Env: | Where-Object Name -Match '^PG|^RAILWAY_|^DB_|^APP_|^ASSOCMAP_OWNER_DIR$') {
    throw 'Use a clean PowerShell 7 window.'
}
Set-Location -LiteralPath "$PSScriptRoot\..\.."
$psql = 'C:\Program Files\PostgreSQL\17\bin\psql.exe'
if (!(Test-Path -LiteralPath $psql -PathType Leaf)) { throw 'PostgreSQL 17 psql is required.' }
$dir = (Resolve-Path -LiteralPath (Read-Host 'Private verified 7g-... folder outside the checkout')).Path
$repo = (Resolve-Path -LiteralPath '..').Path
if ($dir.StartsWith($repo,[StringComparison]::OrdinalIgnoreCase) -or
    (Split-Path -Leaf $dir) -notmatch '^7g-[a-f0-9]{32}$' -or
    (Get-Item -LiteralPath $dir).Attributes.HasFlag([IO.FileAttributes]::ReparsePoint)) {
    throw 'Expected the original external Phase 7G directory.'
}
$archive = Join-Path $dir 'before.dump'
$hash = (Get-Content -Raw -LiteralPath "$archive.sha256").Trim()
if ($hash -notmatch '^[a-f0-9]{64}$' -or (Get-FileHash -LiteralPath $archive).Hash -ne $hash -or
    !(Select-String -Quiet -LiteralPath "$dir\contents.txt" -SimpleMatch 'TABLE DATA assocmap migrations') -or
    !(Test-Path -LiteralPath "$dir\restore-only\cluster\PG_VERSION" -PathType Leaf) -or
    (Test-Path -LiteralPath "$dir\restore-only\cluster\postmaster.pid")) {
    throw 'Recovery evidence is incomplete, changed or still active.'
}
$all = @(Get-ChildItem database/migrations -Filter '*.php' -File | Select-Object -ExpandProperty BaseName)
$added = @('2026_12_18_000005_restore_sqlite_membership_sex_validation','2026_12_29_000001_create_audit_logs_table')
$base = @($all | Where-Object { $_ -notin $added })
$inventory = @(Get-Content -LiteralPath "$dir\source-inventory.txt")
$installed = @($inventory -cmatch '^ledger\|\d+\|[^|]+\|\d+$' | ForEach-Object { $_.Split('|')[2] })
if ($all.Count -ne 64 -or $base.Count -ne 62 -or $installed.Count -ne 62 -or
    (Compare-Object -CaseSensitive $base $installed) -or
    @($inventory -cmatch '^option\|').Count -ne 734 -or
    @($inventory -cmatch '^[a-z_][a-z0-9_]*\|[0-9]+\|([a-f0-9]{32}|t|f)$').Count -ne 66) {
    throw 'Retained inventory or release names differ from Phase 7G.'
}
$endpoint = (Read-Host 'Confirmed Development session pooler hostname').Trim()
$ref = (Read-Host 'Confirmed Development project reference').Trim()
$refHash = [Convert]::ToHexString([Security.Cryptography.SHA256]::HashData([Text.Encoding]::UTF8.GetBytes($ref)))
if ($endpoint -cnotmatch '^[a-z0-9-]+\.pooler\.supabase\.com$' -or
    $refHash -ne 'a427c5b345f274b276c171397ae49f46390926930c5629e3e49ba7cacb0cd7f5') {
    throw 'Expected the reviewed Development target.'
}
$ca = (Resolve-Path -LiteralPath (Read-Host 'Trusted CA file path')).Path
$pin = (Read-Host 'Independent CA SHA256').Trim()
if ((Get-FileHash -LiteralPath $ca).Hash -ne $pin) { throw 'Untrusted CA.' }
if ((Read-Host 'Type RESTORED only if this exact archive passed the prior independent restore and the cluster stopped') -cne 'RESTORED') {
    throw 'Prior restore not confirmed.'
}
$env:PGSSLMODE = 'verify-full'
$env:PGSSLROOTCERT = $ca
$env:PGCONNECT_TIMEOUT = '15'
$pg = @('-X','-W','-P','pager=off','-h',$endpoint,'-p','5432','-d','postgres','-v','ON_ERROR_STOP=1','-v','expected_database=postgres')
$owner = @('-U',"postgres.$ref",'-v','expected_role=postgres')
$phase7gReady = $true
Write-Host 'Prior recovery evidence checked. No connection made. Run the read-only capstone review next.'
