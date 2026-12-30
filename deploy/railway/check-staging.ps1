#Requires -Version 5.1
<# Read-only local preflight. Does NOT deploy or access any remote service. #>
param([string]$Repository = (Resolve-Path (Join-Path $PSScriptRoot '..\..')).Path)
$ErrorActionPreference = 'Stop'
$repo = (Resolve-Path $Repository).Path
$branch = (& git -C $repo branch --show-current).Trim()
if ($LASTEXITCODE -ne 0 -or $branch -ne 'feature/f06-wordpress-portal') {
    throw "Expected the WordPress feature branch, got: $branch"
}
$changes = & git -C $repo status --porcelain
if ($LASTEXITCODE -ne 0) { throw 'Git status failed.' }
Write-Host "Branch: $branch" -ForegroundColor Cyan
if ($changes) {
    Write-Warning 'There are uncommitted files. Commit the staging scaffold before connecting this branch to Railway.'
    Write-Host ($changes -join "`n")
}
$required = @(
 'Dockerfile', 'composer.lock', 'docker/entrypoint.sh',
 'wordpress-poc/Dockerfile',
 'wordpress-poc/themes/gef-portal/functions.php',
 'wordpress-poc/mu-plugins/gef-portal-features.php',
 'wordpress-poc/deploy/railway/wp-extra-config.php',
 'deploy/railway/gateway/Dockerfile',
 'deploy/railway/gateway/Caddyfile'
)
foreach ($relative in $required) {
    if (-not (Test-Path -LiteralPath (Join-Path $repo $relative) -PathType Leaf)) {
        throw "Missing required staging file: $relative"
    }
}
$tracked = & git -C $repo ls-files --cached --full-name
if ($LASTEXITCODE -ne 0) { throw 'Cannot check tracked files.' }
$secrets = @($tracked | Where-Object { $_ -match '(^|/)(\.env|wordpress\.sql|\.env\.local|wp-config\.php)$' })
if ($secrets.Count -gt 0) {
    throw ('Potential secrets tracked by Git: ' + ($secrets -join ', '))
}
Write-Host 'PASS: Staging scaffold is present and sensitive file names are not tracked.' -ForegroundColor Green
Write-Warning 'Separate checks still required: database backup restoration, Railway credentials, WordPress login/TOTP, Laravel roles, HTTPS redirects and uploads.'
