# Offline only. Use existing source files as synthetic hash inputs, never a profile or backup.
$ErrorActionPreference = 'Stop'
$runtime = (Resolve-Path -LiteralPath "$PSScriptRoot\..\..\database\runtime").Path
$helper = Join-Path $runtime 'Get-RailwayCapstonePolicy.ps1'
$phase7gReady = $true
$ref = 'a' * 20
$owner = @('-U', "postgres.$ref")
$endpoint = 'synthetic.pooler.supabase.com'
$pg = @('-h', $endpoint)
$archive = Join-Path $runtime 'assert-capstone-owner.sql'
$hash = (Get-FileHash -LiteralPath $archive).Hash
$ca = Join-Path $runtime 'preflight-capstone.sql'
$pin = (Get-FileHash -LiteralPath $ca).Hash

function Assert-CapstoneRefusal([scriptblock] $Check, [string] $Reason) {
    try { & $Check | Out-Null }
    catch {
        if ($_.Exception.Message -like "*$Reason*") { return }
        throw
    }
    throw "Did not reject $Reason"
}

if (Get-ChildItem Env: | Where-Object Name -Match '^PG|^RAILWAY_|^DB_|^APP_|^ASSOCMAP_OWNER_DIR$') {
    throw 'Use a clean, separate shell for the offline test.'
}
try {
    $env:PGSSLMODE = 'verify-full'
    $env:PGSSLROOTCERT = $ca
    $review = @(& $helper)
    $target = 'e66c5fa9-8573-4633-844a-d418a6ab71e9/bd425ecc-d05e-43cc-96d1-682141116d6c/a32073d6-7438-4ae7-8176-91a196bb8120'
    $boundary = Get-Content -Raw -LiteralPath "$runtime\assert-runtime-boundary.sql"
    if ($review -cnotcontains "railway_capstone_target=$target" -or
        !$boundary.Contains("AND :'railway_capstone_target' = '$target'")) {
        throw 'Railway policy and SQL must select grand-gratitude in staging'
    }
    if ($review.Count -ne 16 -or $review -cnotcontains 'capstone_operation=review' -or
        $review -cnotcontains 'railway_capstone_template1=reviewed_public_v1' -or
        $review -cnotcontains 'runtime_queue=assocmap_capstone_staging' -or
        $review -cnotcontains 'runtime_cache_prefix=assocmap_capstone_staging_' -or
        $review -cnotcontains 'training_writes=false' -or $review -match '^supabase_development_ref=') {
        throw 'Wrong default policy'
    }
    foreach ($operationName in 'provision','activate','verify') {
        $selected = @(& $helper -Operation $operationName)
        if ($selected -cnotcontains "capstone_operation=$operationName" -or
            $selected -cnotcontains "railway_capstone_target=$target" -or
            $selected -cnotcontains 'railway_capstone_template1=reviewed_public_v1') {
            throw 'Wrong operation'
        }
    }
    Assert-CapstoneRefusal { $phase7gReady = $false; & $helper } 'recovery archive'
    Assert-CapstoneRefusal { $hash = 'changed'; & $helper } 'recovery archive'
    Assert-CapstoneRefusal { $ref = 'b' * 20; & $helper } 'project differs'
    Assert-CapstoneRefusal { $endpoint = 'other.pooler.supabase.com'; & $helper } 'endpoint'
    Assert-CapstoneRefusal { $pin = 'changed'; & $helper } 'pinned CA'
    $env:PGSSLMODE = 'require'
    Assert-CapstoneRefusal { & $helper } 'TLS settings'
    $env:PGSSLMODE = 'verify-full'
    $env:PGSERVICE = 'synthetic'
    Assert-CapstoneRefusal { & $helper } 'overrides'
    $env:PGSERVICE = $null
    $env:RAILWAY_ENVIRONMENT_NAME = 'production'
    Assert-CapstoneRefusal { & $helper } 'overrides'
    # Check the actual include paths and signature list without evaluating SQL or opening a database.
    $template = Get-Content -Raw -LiteralPath "$runtime\template1-creators.sql"
    $objects = Get-Content -Raw -LiteralPath "$runtime\reviewed-creators.sql"
    $signatures = [regex]::Matches($objects, "'(pg_catalog\.[^']+)'::regprocedure") |
        ForEach-Object { $_.Groups[1].Value }
    $expected = @('pg_catalog.lo_creat(integer)', 'pg_catalog.lo_create(oid)', 'pg_catalog.lo_from_bytea(oid,bytea)')
    if ($signatures.Count -ne 3 -or (Compare-Object -CaseSensitive $expected $signatures)) {
        throw 'Unexpected constructor signature list'
    }
    if ($template -notmatch "(?s)\\set allowed_creators '\{\}'\s+\\if :\{\?railway_capstone_template1\}.*\\if :capstone_template_ok\s+\\ir reviewed-creators\.sql" -or
        !$template.Contains("NOT :{?supabase_development_ref}") -or
        !$template.Contains("current_database() = 'template1'")) {
        throw 'Template grants must reset and require a verified, separate capstone selection'
    }
    foreach ($file in 'preflight-capstone.sql','check-template1.sql') {
        $source = Get-Content -Raw -LiteralPath "$runtime\$file"
        if ($source -notmatch '(?s)\\connect -reuse-previous=on template1\s+BEGIN .*?READ ONLY;.*?\\ir template1-creators\.sql' -or
            !$source.Contains("p.oid <> ALL(:'allowed_creators'::oid[])")) {
            throw "Missing independent template review in $file"
        }
    }
    Write-Output 'Passed 4 policy selections, 8 denial cases and target and template SQL source checks. No database connection.'
} finally {
    $env:PGSSLMODE = $env:PGSSLROOTCERT = $env:PGSERVICE = $env:RAILWAY_ENVIRONMENT_NAME = $null
}
