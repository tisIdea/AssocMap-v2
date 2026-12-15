[CmdletBinding()]
param([switch] $IncludeAccountTests)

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
    if ($LASTEXITCODE -ne 0 -or $modules -notcontains 'pdo_pgsql' -or $modules -notcontains 'gd') {
        throw 'Enable pdo_pgsql and gd in the PHP CLI configuration.'
    }

    $context = & $docker context show
    if ($LASTEXITCODE -ne 0) { throw 'Docker Desktop must be running.' }
    $endpoint = & $docker context inspect --format '{{.Endpoints.docker.Host}}' $context
    if ($LASTEXITCODE -ne 0 -or $endpoint -notmatch '^npipe:/+\./pipe/') {
        throw 'Select a local Docker Desktop context before starting the smoke suite.'
    }

    $runArgs = @(
        'run', '--detach', '--rm', '--name', $name, '--publish', '127.0.0.1:55433:5432',
        '--env', 'POSTGRES_DB=postgres', '--env', 'POSTGRES_USER=assocmap_roster_test',
        '--env', 'POSTGRES_PASSWORD=assocmap_roster_test', 'postgis/postgis:18-3.7'
    )
    $containerId = & $docker @runArgs
    if ($LASTEXITCODE -ne 0 -or $containerId -notmatch '^[0-9a-f]{64}$') {
        throw 'Could not start the disposable PostGIS container. Check Docker Desktop and loopback port 55433.'
    }
    $container = $containerId

    $ready = $false
    for ($attempt = 0; $attempt -lt 30; $attempt++) {
        & $docker exec $container pg_isready -q -h 127.0.0.1 -U assocmap_roster_test -d postgres
        if ($LASTEXITCODE -eq 0) {
            $ready = $true
            break
        }
        Start-Sleep -Seconds 2
    }
    if (-not $ready) { throw 'The disposable database did not become ready within 60 seconds.' }

    # The image initializes PostGIS in its default databases. Start the app from a pristine template.
    & $docker exec $container psql -X -v ON_ERROR_STOP=1 -U assocmap_roster_test -d postgres -c 'CREATE DATABASE assocmap_roster_test TEMPLATE template0'
    if ($LASTEXITCODE -ne 0) { throw 'Could not create the empty test database.' }

    $tests = @('tests/Feature/CoreBackendSmokeTest.php', 'tests/Feature/AssociationOperationsTest.php',
        'tests/Feature/ProjectWorkflowTest.php', 'tests/Feature/ProjectManagementTest.php')
    if ($IncludeAccountTests) {
        $tests += @('tests/Feature/FieldOfficerAccountTest.php', 'tests/Feature/AccountSecurityTest.php')
    }

    & $php vendor/bin/phpunit -c phpunit.pgsql.xml --do-not-cache-result @tests
    if ($LASTEXITCODE -ne 0) { throw "The smoke suite returned exit code $LASTEXITCODE." }

    $ledger = & $docker exec $container psql -X -At -v ON_ERROR_STOP=1 -U assocmap_roster_test -d assocmap_roster_test -c 'SELECT migration FROM assocmap.migrations ORDER BY migration'
    $expected = @(Get-ChildItem -File -LiteralPath 'database/migrations' -Filter '*.php' | ForEach-Object BaseName)
    if ($LASTEXITCODE -ne 0 -or !$ledger -or (Compare-Object $expected @($ledger))) {
        throw 'The migration ledger does not match the source files.'
    }

    $extensionQuery = "SELECT extname || ':' || nspname FROM pg_extension JOIN pg_namespace ON extnamespace = pg_namespace.oid WHERE extname IN ('btree_gist', 'postgis') ORDER BY extname"
    $extensions = & $docker exec $container psql -X -At -v ON_ERROR_STOP=1 -U assocmap_roster_test -d assocmap_roster_test -c $extensionQuery
    if ($LASTEXITCODE -ne 0 -or !$extensions -or (Compare-Object @('btree_gist:extensions', 'postgis:extensions') @($extensions))) {
        throw 'The migration chain did not install both expected extensions in the empty database.'
    }
    Write-Output "$($expected.Count) migrations applied. btree_gist and postgis installed in the extensions schema."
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
