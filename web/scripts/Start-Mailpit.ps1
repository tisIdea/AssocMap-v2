$ErrorActionPreference = 'Stop'
$directory = Join-Path $PSScriptRoot '..\..\.private\mailpit\v1.35.1'
$binary = Join-Path $directory 'mailpit.exe'
if (-not (Test-Path -LiteralPath $binary -PathType Leaf)) {
    throw 'Install the Mailpit v1.35.1 Windows x64 binary in .private\mailpit\v1.35.1 at the repository root.'
}
if ((Get-FileHash -LiteralPath $binary -Algorithm SHA256).Hash -ne '2B51B1E3B143C70C2B22EA7B8F4C44F269152F107659F9ECBB1B044A07A9173E') {
    throw 'Unexpected Mailpit executable. Check the Windows x64 release.'
}
if (Get-ChildItem Env: | Where-Object { $_.Name -like 'MP_*' }) {
    throw 'Use a clean shell without MP_* overrides or forwarding settings.'
}
$path = (Resolve-Path -LiteralPath $binary).Path
$server = Get-Process -Name mailpit -ErrorAction SilentlyContinue | Where-Object { $_.Path -eq $path }
if (-not $server) {
    $listeners = [Net.NetworkInformation.IPGlobalProperties]::GetIPGlobalProperties().GetActiveTcpListeners()
    if ($listeners | Where-Object { $_.Port -in 1025, 8025 }) {
        throw 'Port 1025 or 8025 is already in use.'
    }
    $server = Start-Process -FilePath $binary -WorkingDirectory $directory -WindowStyle Hidden -PassThru -ArgumentList @(
        '--listen', '127.0.0.1:8025', '--smtp', '127.0.0.1:1025', '--disable-version-check', '--max', '100'
    )
}
for ($attempt = 0; $attempt -lt 10; $attempt++) {
    Start-Sleep -Milliseconds 500
    if ($server.HasExited) { throw 'Mailpit exited during startup.' }
    $status = curl.exe --noproxy '*' --silent --max-time 3 --output NUL --write-out '%{http_code}' http://127.0.0.1:8025/readyz
    if ($LASTEXITCODE -eq 0 -and $status -eq '200') {
        Write-Output "Mailpit is ready at http://127.0.0.1:8025/ (PID $($server.Id))"
        return
    }
}
throw "Mailpit did not report ready. Check process $($server.Id)."
