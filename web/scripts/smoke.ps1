$ErrorActionPreference = 'Stop'

foreach ($setting in @('DB_URL', 'PGHOSTADDR', 'PGSERVICE', 'PGSERVICEFILE', 'PGSYSCONFDIR', 'PGOPTIONS', 'DOCKER_HOST')) {
    if ([Environment]::GetEnvironmentVariable($setting)) {
        throw "Clear $setting in this PowerShell session before running the disposable smoke suite."
    }
}

$docker = (Get-Command docker.exe -ErrorAction Stop).Source
$php = (Get-Command php.exe -ErrorAction Stop).Source
$name = 'assocmap-smoke-' + [guid]::NewGuid().ToString('N')
$container = $null

Push-Location (Split-Path $PSScriptRoot -Parent)
try {
    if (-not (Test-Path -LiteralPath 'vendor/autoload.php')) {
        throw 'Install the locked PHP dependencies with composer install from web/ first.'
    }
    $modules = & $php -m
    if ($LASTEXITCODE -ne 0 -or $modules -notcontains 'pdo_pgsql') {
        throw 'Enable pdo_pgsql in the PHP CLI configuration.'
    }

    $context = & $docker context show
    if ($LASTEXITCODE -ne 0) { throw 'Docker Desktop must be running.' }
    $endpoint = & $docker context inspect --format '{{.Endpoints.docker.Host}}' $context
    if ($LASTEXITCODE -ne 0 -or $endpoint -notmatch '^npipe:/+\./pipe/') {
        throw 'Select a local Docker Desktop context before starting the smoke suite.'
    }

    $runArgs = @(
        'run', '--detach', '--rm', '--name', $name, '--publish', '127.0.0.1:55433:5432',
        '--env', 'POSTGRES_DB=assocmap_roster_test', '--env', 'POSTGRES_USER=assocmap_roster_test',
        '--env', 'POSTGRES_PASSWORD=assocmap_roster_test', 'postgis/postgis:18-3.7'
    )
    $containerId = & $docker @runArgs
    if ($LASTEXITCODE -ne 0 -or $containerId -notmatch '^[0-9a-f]{64}$') {
        throw 'Could not start the disposable PostGIS container. Check Docker Desktop and loopback port 55433.'
    }
    $container = $containerId

    $ready = $false
    for ($attempt = 0; $attempt -lt 30; $attempt++) {
        & $docker exec $container pg_isready -q -h 127.0.0.1 -U assocmap_roster_test -d assocmap_roster_test
        if ($LASTEXITCODE -eq 0) {
            $ready = $true
            break
        }
        Start-Sleep -Seconds 2
    }
    if (-not $ready) { throw 'The disposable database did not become ready within 60 seconds.' }

    & $php vendor/bin/phpunit -c phpunit.pgsql.xml tests/Feature/CoreBackendSmokeTest.php --do-not-cache-result
    if ($LASTEXITCODE -ne 0) { throw "The smoke suite returned exit code $LASTEXITCODE." }
}
finally {
    try {
        if ($container) {
            & $docker stop $container | Out-Null
            if ($LASTEXITCODE -ne 0) { throw "Could not stop the disposable container $container." }
        }
    }
    finally {
        Pop-Location
    }
}
