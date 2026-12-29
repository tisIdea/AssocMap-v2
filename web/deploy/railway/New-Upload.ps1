[CmdletBinding()]
param()

$ErrorActionPreference = 'Stop'
$repo = (Resolve-Path -LiteralPath (Join-Path $PSScriptRoot '../../..')).Path
$upload = Join-Path ([System.IO.Path]::GetTempPath()) ('assocmap-railway-upload-' + [guid]::NewGuid().ToString('N'))

$sourceDirectories = @('web/app','web/bootstrap','web/config','web/database/migrations','web/public','web/resources','web/routes')
$sourceFiles = @(
    'web/artisan', 'web/composer.json', 'web/composer.lock', 'web/package.json', 'web/package-lock.json',
    'web/reporting/export.py', 'web/reporting/requirements.txt', 'web/vite.config.js', 'web/database/ProjectWorkflowConstraints.php', 'web/scripts/copy-id-assets.cjs',
    'web/railpack.json', 'web/Caddyfile', 'web/php.ini', 'web/start-container.sh',
    'web/deploy/railway/capstone.sh', 'web/deploy/railway/Caddyfile.capstone',
    'web/deploy/railway/install-pdf.sh', 'web/deploy/railway/process.sh', 'web/deploy/railway/supervisord.conf'
)

$missing = @(git -C $repo ls-files --others --exclude-standard -- $sourceDirectories $sourceFiles)
if ($LASTEXITCODE -ne 0 -or $missing.Count -gt 0) {
    throw 'Review untracked application files before preparing a release. The upload includes tracked sources only.'
}

$runtimeFiles = @(git -C $repo ls-files -- $sourceDirectories)
if ($LASTEXITCODE -ne 0 -or $runtimeFiles.Count -eq 0) {
    throw 'Could not enumerate the tracked AssocMap application files.'
}

$allFiles = @($runtimeFiles + $sourceFiles | Sort-Object -Unique)
foreach ($name in $allFiles) {
    if ($name -match '(?i)(^|/)(\.env[^/]*|auth\.json|hot|storage|backups?|dumps?)(/|$)|\.(?:pdf|sql|dump|bak|old|zip|7z|tar|gz|xlsx?|csv|pem|pfx|key)$' -or
        $name -match '^web/(?:public/(?:build|vendor)/|bootstrap/cache/(?!\.gitignore$))') {
        throw "Excluded file in the allowed source paths: $name"
    }

    $file = Get-Item -LiteralPath (Join-Path $repo $name) -Force
    if ($file.PSIsContainer -or ($file.Attributes -band [IO.FileAttributes]::ReparsePoint)) {
        throw "Expected a regular source file: $name"
    }

    $destination = Join-Path $upload $name.Substring(4)
    New-Item -ItemType Directory -Path ([IO.Path]::GetDirectoryName($destination)) -Force | Out-Null
    Copy-Item -LiteralPath $file.FullName -Destination $destination
}

Write-Verbose "Prepared $($allFiles.Count) files in $upload"
Write-Output $upload
