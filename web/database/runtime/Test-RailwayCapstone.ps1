#requires -Version 7.4
# Run from the original or resumed owner shell. This entry point only runs the read-only review.
$ErrorActionPreference = 'Stop'
$PSNativeCommandUseErrorActionPreference = $true
$reviewArgs = @(& "$PSScriptRoot\Get-RailwayCapstonePolicy.ps1")
& 'C:\Program Files\PostgreSQL\17\bin\psql.exe' -X -W -q -P pager=off -v ON_ERROR_STOP=1 `
    -h $endpoint -p 5432 -d postgres -U "postgres.$ref" -v expected_database=postgres -v expected_role=postgres `
    @reviewArgs -f "$PSScriptRoot\preflight-capstone.sql"
if ($LASTEXITCODE -ne 0) { throw 'Capstone review failed. Do not provision roles.' }
