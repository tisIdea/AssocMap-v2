#requires -Version 7.4
# Synthetic files only. The session initializer has no SQL entry point.
$ErrorActionPreference = 'Stop'
$runtime = (Resolve-Path -LiteralPath "$PSScriptRoot\..\..\database\runtime").Path
$source = Get-Content -Raw -LiteralPath "$runtime\Resume-RailwayCapstone.ps1"
$pinPattern = "a427c5b345f274b276c171397ae49f46390926930c5629e3e49ba7cacb0cd7f5"
if (!$source.Contains($pinPattern) -or !(Select-String -Quiet -SimpleMatch -LiteralPath "$runtime\assert-runtime-boundary.sql" -Pattern $pinPattern)) {
    throw 'Review the release pin.'
}
if (Get-ChildItem Env: | Where-Object Name -Match '^PG|^RAILWAY_|^DB_|^APP_|^ASSOCMAP_OWNER_DIR$') { throw 'Use a clean shell.' }
$fixture = Join-Path ([IO.Path]::GetTempPath()) ('7g-'+[guid]::NewGuid().ToString('N'))
$fakeRef = 'a' * 20
$fakePin = [Convert]::ToHexString([Security.Cryptography.SHA256]::HashData([Text.Encoding]::UTF8.GetBytes($fakeRef)))
$stub = $source.Replace($pinPattern,$fakePin).Replace('$PSScriptRoot\..\..','$runtime\..\..')
$script = [scriptblock]::Create($stub)
function Test-ResumeCase([string] $ExpectedFailure = '', [string] $Answer = 'RESTORED', [string] $Project = $fakeRef) {
    $answers = [Collections.Generic.Queue[string]]::new()
    foreach ($item in $fixture,'fake.pooler.supabase.com',$Project,"$fixture\ca.pem",$fakeCA,$Answer) { $answers.Enqueue($item) }
    function Read-Host([string] $Prompt) { return $answers.Dequeue() }
    try {
        . $script
        if ($ExpectedFailure -or !$phase7gReady -or $env:PGSSLMODE -ne 'verify-full') { throw 'Unexpected resume result.' }
        $policy = @(& "$runtime\Get-RailwayCapstonePolicy.ps1")
        if ($policy -cnotcontains 'capstone_operation=review') { throw 'Missing review arguments.' }
    } catch {
        if (!$ExpectedFailure -or !$_.Exception.Message.Contains($ExpectedFailure) -or $phase7gReady) { throw }
    } finally {
        $env:PGSSLMODE = $env:PGSSLROOTCERT = $env:PGCONNECT_TIMEOUT = $null
    }
}
Push-Location
try {
    New-Item -ItemType Directory -Path "$fixture\restore-only\cluster" -Force | Out-Null
    '17' | Set-Content -LiteralPath "$fixture\restore-only\cluster\PG_VERSION"
    'fixture' | Set-Content -LiteralPath "$fixture\before.dump"
    'TABLE DATA assocmap migrations' | Set-Content -LiteralPath "$fixture\contents.txt"
    (Get-FileHash -LiteralPath "$fixture\before.dump").Hash | Set-Content -LiteralPath "$fixture\before.dump.sha256"
    'synthetic' | Set-Content -LiteralPath "$fixture\ca.pem"
    $fakeCA = (Get-FileHash -LiteralPath "$fixture\ca.pem").Hash
    $names = Get-ChildItem "$runtime\..\migrations" -Filter '*.php' -File | Where-Object BaseName -NotIn '2026_12_18_000005_restore_sqlite_membership_sex_validation','2026_12_29_000001_create_audit_logs_table'
    $rows = @($names | ForEach-Object { "ledger|1|$($_.BaseName)|26" }) + (@('option|a|b') * 734) + (@('table|1|t') * 66)
    $rows | Set-Content -LiteralPath "$fixture\source-inventory.txt"
    Test-ResumeCase
    Test-ResumeCase 'Prior restore not confirmed' 'NO'
    Test-ResumeCase 'reviewed Development target' 'RESTORED' ('b' * 20)
    'incomplete' | Set-Content -LiteralPath "$fixture\source-inventory.txt"
    Test-ResumeCase 'Retained inventory'
    'changed' | Set-Content -LiteralPath "$fixture\before.dump"
    Test-ResumeCase 'Recovery evidence'
    Write-Host 'Passed synthetic resume and four refusal cases. No database access.'
} finally {
    Pop-Location
    $resolved = (Resolve-Path -LiteralPath $fixture).Path
    if ($resolved -eq $fixture -and (Split-Path -Parent $resolved) -eq [IO.Path]::GetTempPath().TrimEnd('\') -and
        (Split-Path -Leaf $resolved) -match '^7g-[0-9a-f]{32}$') {
        Remove-Item -LiteralPath $resolved -Recurse -Force
    }
}
