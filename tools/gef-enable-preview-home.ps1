$ErrorActionPreference = 'Stop'
# Only switch a pristine Laravel default routes/web.php. No other route is overwritten.
$root = (Get-Location).Path
$target = Join-Path $root 'routes\web.php'
$replacement = Join-Path $PSScriptRoot 'gef-preview-root.php'
if (-not (Test-Path (Join-Path $root 'artisan') -PathType Leaf) -or -not (Test-Path $target -PathType Leaf)) {
    throw 'Run from the Laravel project root.'
}
$current = Get-Content -LiteralPath $target -Raw
$next = Get-Content -LiteralPath $replacement -Raw
if (($current -replace '\r\n', "`n").Trim() -eq ($next -replace '\r\n', "`n").Trim()) {
    Write-Host 'GEF homepage route already enabled.'
    return
}
$default = @'
\A\s*<\?php\s+use\s+Illuminate\\Support\\Facades\\Route\s*;\s*Route::get\s*\(\s*'/'\s*,\s*function\s*\(\s*\)\s*\{\s*return\s+view\s*\(\s*'welcome'\s*\)\s*;\s*\}\s*\)\s*;\s*\z
'@
if ($current -cnotmatch $default.Trim()) {
    throw 'routes/web.php is not the standard Laravel welcome-only file. No changes made. Review the complete file before merging the proposed root route.'
}
& php -l $replacement
if ($LASTEXITCODE -ne 0) { throw 'Proposed route file failed PHP lint. No changes made.' }
$backup = Join-Path ([System.IO.Path]::GetTempPath()) ('gef-routes-web-' + (Get-Date -Format 'yyyyMMdd-HHmmss') + '-' + [guid]::NewGuid().ToString('N') + '.php.bak')
Copy-Item -LiteralPath $target -Destination $backup
Copy-Item -LiteralPath $replacement -Destination $target -Force
Write-Host "GEF homepage enabled. Backup: $backup"
Write-Host 'Run php artisan optimize:clear, then php artisan gef:demo-check --require-home.'
