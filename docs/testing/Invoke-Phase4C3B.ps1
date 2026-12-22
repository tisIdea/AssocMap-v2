[CmdletBinding()]
param(
    [Parameter(Mandatory)]
    [ValidateSet('preflight', 'apply', 'verify')]
    [string]$Phase
)

$ErrorActionPreference = 'Stop'
$repo = (Resolve-Path -LiteralPath (Join-Path $PSScriptRoot '../..')).Path
$php = 'C:\php8427\php.exe'
$revision = '28448b7225cf886d133f5454b50ac677d9e8a157'

$branch = & git --no-optional-locks -C $repo branch --show-current
if ($LASTEXITCODE -ne 0 -or $branch -cne 'project-phase-4') {
    throw 'STOP: Wrong repository or branch.'
}

$sources = @('web/database/migrations', 'web/database/ProjectWorkflowConstraints.php')
& git --no-optional-locks -C $repo diff --quiet --no-ext-diff $revision -- @sources
if ($LASTEXITCODE -ne 0) {
    throw 'STOP: Migration sources differ from the rehearsed revision or Git could not verify them.'
}

Push-Location -LiteralPath $repo
try {
    & $php -d display_errors=0 -d log_errors=0 (Join-Path $PSScriptRoot 'phase4c3b.php') $Phase
    if ($LASTEXITCODE -ne 0) {
        throw "STOP: $Phase failed. Inspect the reported stage before continuing."
    }
} finally {
    Pop-Location
}
