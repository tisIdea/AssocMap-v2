param(
    [ValidateSet('Backup','Rehearse','RehearseProjects','VerifyProjects','Validate')]
    [string]$Mode = 'Validate',
    [string]$BackupDirectory,
    [string]$ResumeCluster
)

$ErrorActionPreference = 'Stop'
$repo = (Resolve-Path -LiteralPath (Join-Path $PSScriptRoot '../..')).Path
$php = (Get-Command php.exe -ErrorAction Stop).Source

function Assert-PlainDirectory([string]$Path) {
    $item = Get-Item -LiteralPath $Path
    if (-not $item.PSIsContainer -or ($item.Attributes -band [IO.FileAttributes]::ReparsePoint)) {
        throw "Expected a regular directory at $Path"
    }
}

function New-PrivateDirectory([string]$Path) {
    if (Test-Path -LiteralPath $Path) { throw "Directory already exists: $Path" }
    $sid = [Security.Principal.WindowsIdentity]::GetCurrent().User
    $acl = New-Object Security.AccessControl.DirectorySecurity
    $acl.SetAccessRuleProtection($true, $false)
    $rule = New-Object Security.AccessControl.FileSystemAccessRule(
        $sid, 'FullControl', 'ContainerInherit,ObjectInherit', 'None', 'Allow'
    )
    $acl.AddAccessRule($rule)
    if ($PSVersionTable.PSEdition -eq 'Core') {
        [IO.FileSystemAclExtensions]::CreateDirectory($acl, $Path) | Out-Null
    } else {
        [IO.Directory]::CreateDirectory($Path, $acl) | Out-Null
    }
}

$program = Join-Path $PSScriptRoot 'phase4c3a.php'

if ($Mode -eq 'Validate') {
    & $php -l $program
    exit $LASTEXITCODE
}

if ($env:ASSOCMAP_4C3A_BACKUP_ROOT -notmatch '\A[A-Za-z]:[\\/]') {
    throw 'Set ASSOCMAP_4C3A_BACKUP_ROOT to the approved absolute private backup root.'
}
$root = ([IO.Path]::GetFullPath($env:ASSOCMAP_4C3A_BACKUP_ROOT)).TrimEnd([char[]]'\/')
Assert-PlainDirectory ([IO.Path]::GetDirectoryName($root))
if (!(Test-Path -LiteralPath $root) -and $Mode -eq 'Backup') { New-PrivateDirectory $root }
Assert-PlainDirectory $root
if ($Mode -eq 'Backup') {
    if ($BackupDirectory) { throw 'Backup mode creates a new timestamped directory.' }
    $BackupDirectory = Join-Path $root ("assocmap-dev-{0}-{1}" -f [DateTime]::UtcNow.ToString('yyyyMMddTHHmmssZ'), [guid]::NewGuid().ToString('N').Substring(0, 8))
    New-PrivateDirectory $BackupDirectory
}
$BackupDirectory = [IO.Path]::GetFullPath($BackupDirectory)
if ([IO.Path]::GetDirectoryName($BackupDirectory) -ine $root -or
    [IO.Path]::GetFileName($BackupDirectory) -notmatch '^assocmap-dev-\d{8}T\d{6}Z-[0-9a-f]{8}$') {
    throw 'Expected a Phase 4C.3A backup directory directly under the configured private backup root.'
}
Assert-PlainDirectory $BackupDirectory
if ($ResumeCluster) {
    if ($Mode -ne 'Rehearse' -or $ResumeCluster -notmatch '^rehearsal-pg17-[0-9a-f]{8}$') {
        throw 'Resume requires an exact isolated rehearsal directory name.'
    }
    Assert-PlainDirectory (Join-Path $BackupDirectory $ResumeCluster)
}
$acl = Get-Acl -LiteralPath $BackupDirectory
$sid = [Security.Principal.WindowsIdentity]::GetCurrent().User
$rules = $acl.GetAccessRules($true, $true, [Security.Principal.SecurityIdentifier])
if (!$acl.AreAccessRulesProtected -or $rules.Count -ne 1 -or $rules[0].IdentityReference -ne $sid -or
    $rules[0].AccessControlType -ne 'Allow' -or ($rules[0].FileSystemRights -band 'FullControl') -ne 'FullControl') {
    throw 'Private directory ACL is not restricted to the current Windows user.'
}

Write-Output "Private backup directory: $BackupDirectory"
$env:ASSOCMAP_4C3A_MODE = $Mode
$env:ASSOCMAP_4C3A_DIRECTORY = $BackupDirectory
Remove-Item -LiteralPath Env:ASSOCMAP_4C3A_RESUME -ErrorAction SilentlyContinue
if ($ResumeCluster) { $env:ASSOCMAP_4C3A_RESUME = $ResumeCluster }
Push-Location -LiteralPath $repo
try {
    & $php $program
    $result = $LASTEXITCODE
} finally {
    Pop-Location
    Remove-Item -LiteralPath Env:ASSOCMAP_4C3A_MODE,Env:ASSOCMAP_4C3A_DIRECTORY,Env:ASSOCMAP_4C3A_RESUME -ErrorAction SilentlyContinue
}
exit $result
