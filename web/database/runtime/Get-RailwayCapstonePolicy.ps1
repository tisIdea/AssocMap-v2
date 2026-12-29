# Returns psql variables only. Uses the verified Phase 7G Window A inputs.
param(
    [ValidateSet('review', 'provision', 'activate', 'verify')]
    [string] $Operation = 'review'
)
$ErrorActionPreference = 'Stop'

if ($phase7gReady -ne $true -or !$archive -or !$hash -or
    (Get-FileHash -LiteralPath $archive -Algorithm SHA256).Hash -ne $hash) {
    throw 'Use the original Window A with the verified recovery archive.'
}
if (!$endpoint -or $endpoint -cnotmatch '^[a-z0-9-]+\.pooler\.supabase\.com$' -or
    !$ref -or $ref -cnotmatch '^[a-z0-9]{20}$' -or
    $pg -cnotcontains $endpoint -or $owner -cnotcontains "postgres.$ref") {
    throw 'Development endpoint or project differs from Window A.'
}
if ($env:PGSSLMODE -cne 'verify-full' -or !$ca -or $env:PGSSLROOTCERT -cne $ca -or
    (Get-FileHash -LiteralPath $ca -Algorithm SHA256).Hash -ne $pin) {
    throw 'Verify the pinned CA and TLS settings in Window A.'
}
if (Get-ChildItem Env: | Where-Object { $_.Name -match '^PG|^RAILWAY_|^DB_|^APP_|^ASSOCMAP_OWNER_DIR$' -and
        $_.Name -notin 'PGSSLMODE','PGSSLROOTCERT','PGCONNECT_TIMEOUT' }) {
    throw 'Unexpected connection overrides in Window A.'
}

# Owner-declared Railway project / environment / service. Recheck the platform before deployment.
@(
    '-v', "railway_capstone_ref=$ref",
    '-v', "railway_capstone_host=$endpoint",
    '-v', 'railway_capstone_template1=reviewed_public_v1',
    '-v', 'railway_capstone_target=e66c5fa9-8573-4633-844a-d418a6ab71e9/bd425ecc-d05e-43cc-96d1-682141116d6c/a32073d6-7438-4ae7-8176-91a196bb8120',
    '-v', 'runtime_queue=assocmap_capstone_staging',
    '-v', 'runtime_cache_prefix=assocmap_capstone_staging_',
    '-v', 'training_writes=false',
    '-v', "capstone_operation=$Operation"
)
