param(
    [ValidateSet('Start', 'Stop', 'Restart', 'Register', 'Unregister')]
    [string] $Action = 'Start',
    [ValidatePattern('^assocmap-local(-[a-z0-9]+)*$')]
    [string] $Queue = 'assocmap-local'
)

$ErrorActionPreference = 'Stop'
$root = Split-Path -Parent $PSScriptRoot
$name = "AssocMap-$Queue"

if ($Action -eq 'Register') {
    $user = [Security.Principal.WindowsIdentity]::GetCurrent().Name
    $arguments = "-NoProfile -WindowStyle Hidden -ExecutionPolicy Bypass -File `"$PSCommandPath`" -Queue $Queue"
    $command = New-ScheduledTaskAction -Execute 'powershell.exe' -Argument $arguments -WorkingDirectory $root
    $trigger = New-ScheduledTaskTrigger -AtLogOn -User $user
    $principal = New-ScheduledTaskPrincipal -UserId $user -LogonType Interactive -RunLevel Limited
    $settings = New-ScheduledTaskSettingsSet -MultipleInstances IgnoreNew -ExecutionTimeLimit ([TimeSpan]::Zero)
    Register-ScheduledTask -TaskName $name -Action $command -Trigger $trigger -Principal $principal -Settings $settings
    return
}
if ($Action -eq 'Unregister') {
    Unregister-ScheduledTask -TaskName $name
    return
}

$mutex = [Threading.Mutex]::new($false, "Local\$name")
$stop = [Threading.EventWaitHandle]::new($false, 'ManualReset', "Local\$name-stop")
$owned = $false
Push-Location -LiteralPath $root
try {
    try { $owned = $mutex.WaitOne(0) }
    catch [Threading.AbandonedMutexException] { $owned = $true }
    if (-not $owned) {
        if ($Action -eq 'Start') { throw 'This local queue already has a worker.' }
        [void] $stop.Set()
        Write-Host 'Waiting for the current job to finish.'
        $owned = $mutex.WaitOne([TimeSpan]::FromMinutes(3))
        if (-not $owned) { throw 'Stop is pending. Check the worker before restarting.' }
    }
    if ($Action -eq 'Stop') { return }
    [void] $stop.Reset()

    if ($env:APP_CONFIG_CACHE -or (Test-Path bootstrap/cache/config.php) -or
        -not (Test-Path .env.disposable -PathType Leaf)) { throw 'An uncached .env.disposable is required.' }
    foreach ($key in 'DB_URL','PGHOSTADDR','PGSERVICE','PGSERVICEFILE','PGSYSCONFDIR','PGOPTIONS','DB_QUEUE_CONNECTION') {
        if ([Environment]::GetEnvironmentVariable($key)) { throw "Remove the $key override first." }
    }
    $settings = @{}
    foreach ($line in Get-Content -LiteralPath .env.disposable) {
        if ($line -match '^(DB_\w+)=(.*)$') { $settings[$Matches[1]] = $Matches[2].Trim().Trim('"').Trim("'") }
    }
    if ($settings.DB_URL -or $settings.DB_QUEUE_CONNECTION -or $settings.DB_CONNECTION -ne 'pgsql' -or
        $settings.DB_HOST -ne '127.0.0.1' -or $settings.DB_PORT -ne '55433' -or
        $settings.DB_DATABASE -ne 'assocmap_phase1_test') { throw 'Unexpected disposable database settings.' }
    foreach ($key in 'DB_CONNECTION','DB_HOST','DB_PORT','DB_DATABASE','DB_USERNAME','DB_PASSWORD') {
        [Environment]::SetEnvironmentVariable($key, $settings[$key], 'Process')
    }
    $env:DB_SSLMODE = 'disable'
    $env:DB_QUEUE = $Queue
    $env:QUEUE_CONNECTION = 'database'
    $env:MAIL_MAILER = 'array'
    $env:PRIVATE_UPLOADS_DISK = 'local'
    $env:FILESYSTEM_DISK = 'local'
    $env:APP_DEBUG = 'false'
    $env:CACHE_STORE = 'file'
    $php = (Get-Command php.exe -CommandType Application | Select-Object -First 1).Source
    Write-Host "Local worker for $Queue. Mail is simulated. Use -Action Stop to finish gracefully."
    # One job per child lets Windows finish work without signals or a shared queue:restart.
    while (-not $stop.WaitOne(0)) {
        & $php artisan queue:work database --env=disposable "--queue=$Queue" --once --sleep=2 --tries=3 --timeout=60
        if ($LASTEXITCODE -ne 0) { throw 'Local worker exited unsuccessfully.' }
    }
} finally {
    Pop-Location
    if ($owned) { $mutex.ReleaseMutex() }
    $stop.Dispose()
    $mutex.Dispose()
}
