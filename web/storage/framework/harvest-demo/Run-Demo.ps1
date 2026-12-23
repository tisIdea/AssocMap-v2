param([ValidateSet('create','verify')][string] $Mode = 'verify')
$ErrorActionPreference = 'Stop'
$web = (Resolve-Path -LiteralPath (Join-Path $PSScriptRoot '../../..')).Path
Set-Location -LiteralPath $web
$php = 'C:/php8427/php.exe'
$psql = 'C:/Program Files/PostgreSQL/18/bin/psql.exe'
if ((Test-Path -LiteralPath 'bootstrap/cache/config.php') -or $env:APP_CONFIG_CACHE) { throw 'Laravel configuration is cached.' }
Get-ChildItem Env: | Where-Object Name -Match '^(DB_|PG)' | ForEach-Object {
    [Environment]::SetEnvironmentVariable($_.Name, $null, 'Process')
}
Get-Content -LiteralPath .env.disposable | ForEach-Object {
    if ($_ -match '^(DB_\w+)=(.*)$') {
        $key = $Matches[1]
        $value = $Matches[2].Trim().Trim('"').Trim("'")
        if ($value -match 'supabase') { throw 'Unexpected remote database reference.' }
        [Environment]::SetEnvironmentVariable($key, $value, 'Process')
    }
}
$env:DB_URL = ''
$env:DB_SSLMODE = 'disable'
if ("$env:DB_CONNECTION/$env:DB_HOST/$env:DB_PORT/$env:DB_DATABASE/$env:DB_USERNAME" -cne
    'pgsql/127.0.0.1/55433/assocmap_phase1_test/assocmap_phase1_test') { throw 'Unexpected database target.' }
$env:APP_ENV = 'disposable'
$env:APP_DEBUG = 'false'
$env:PRIVATE_UPLOADS_DISK = 'local'
$env:FILESYSTEM_DISK = 'local'
$env:CACHE_STORE = 'file'
$env:CACHE_LIMITER = 'file'
$env:SESSION_DRIVER = 'array'
$env:QUEUE_CONNECTION = 'sync'
$env:MAIL_MAILER = 'array'
$show = & $php artisan db:show --env=disposable --no-ansi 2>&1
if ($LASTEXITCODE -or "$show" -notmatch 'assocmap_phase1_test' -or "$show" -notmatch '127\.0\.0\.1' -or "$show" -notmatch '55433' -or "$show" -match 'supabase') {
    throw 'Artisan did not confirm the disposable connection.'
}
$env:PGPASSWORD = $env:DB_PASSWORD
$env:PGSSLMODE = 'disable'
$sql = "select current_database(),host(inet_server_addr()),inet_server_port(),current_user,(select ssl from pg_stat_ssl where pid=pg_backend_pid())"
$identity = & $psql -X -w -h 127.0.0.1 -p 55433 -d assocmap_phase1_test -U assocmap_phase1_test -v ON_ERROR_STOP=1 -Atc $sql
if ($LASTEXITCODE -or $identity -cne 'assocmap_phase1_test|127.0.0.1|55433|assocmap_phase1_test|f') {
    throw 'The independent PostgreSQL connection did not match the disposable target.'
}

$demoScript = Join-Path $PSScriptRoot 'demo.php'
function Read-Demo([string] $Action) {
    $output = & $php $demoScript $Action
    if ($LASTEXITCODE) { throw "The demo $Action command failed." }
    ($output -join "`n") | ConvertFrom-Json
}

if ($Mode -eq 'verify') {
    $verified = Read-Demo 'verify'
    $verified.demo | ConvertTo-Json -Depth 8
    return
}

$creation = Read-Demo 'create'
$creationFile = Join-Path $PSScriptRoot 'creation-baseline.json'
if ($creation.created -or -not (Test-Path -LiteralPath $creationFile)) {
    $creation | ConvertTo-Json -Depth 12 | Set-Content -LiteralPath $creationFile -Encoding UTF8
}
$fresh = Read-Demo 'verify'
if (($creation.retained_baseline | ConvertTo-Json -Depth 6 -Compress) -cne ($fresh.retained_baseline | ConvertTo-Json -Depth 6 -Compress)) {
    throw 'Fresh connection baseline did not match the committed result.'
}
$fresh | ConvertTo-Json -Depth 12 | Set-Content -LiteralPath (Join-Path $PSScriptRoot 'retained-baseline.json') -Encoding UTF8
$creation | Select-Object created, demo, added_rows | ConvertTo-Json -Depth 10
