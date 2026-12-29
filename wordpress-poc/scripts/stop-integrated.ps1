#Requires -Version 5.1
# Stop the local GEF WordPress gateway and only the Laravel process this starter launched.
# Compose DOWN does not delete WordPress/MariaDB data volumes (never use down -v).
$ErrorActionPreference = 'Stop'
$oldLocation = (Get-Location).Path
$wordpressRoot = (Resolve-Path (Join-Path $PSScriptRoot '..')).Path
$composeArgs = @('-f', 'compose.yaml', '-f', 'compose.gateway.yaml', '-f', 'compose.integrated.yaml')
$pidFile = Join-Path (Join-Path $env:LOCALAPPDATA 'GEF-F06-Local') 'laravel.pid'

try {
    Set-Location $wordpressRoot
    & docker compose @composeArgs down
    if ($LASTEXITCODE -ne 0) { Write-Warning 'Docker reported a problem stopping the integrated containers.' }

    if (Test-Path -LiteralPath $pidFile) {
        $storedPidText = (Get-Content -LiteralPath $pidFile -Raw).Trim()
        if ($storedPidText -match '^\d+$') {
            $trackedProcess = Get-CimInstance Win32_Process -Filter "ProcessId = $storedPidText" -ErrorAction SilentlyContinue
            if ($null -ne $trackedProcess -and $trackedProcess.Name -match '^php(\.exe)?$' -and $trackedProcess.CommandLine -match 'artisan\s+serve') {
                & taskkill.exe /T /F /PID $storedPidText
                Write-Host "Stopped the Laravel backend started by this script (PID $storedPidText)." -ForegroundColor Cyan
            } elseif ($null -ne $trackedProcess) {
                Write-Warning "PID $storedPidText is not the expected Laravel process; leaving it untouched."
            }
        }
        Remove-Item -LiteralPath $pidFile -Force
    } else {
        Write-Host 'If you started Laravel manually in another terminal, press Ctrl+C in that terminal.'
    }
    Write-Host 'Integrated GEF environment stopped. WordPress and database volumes are preserved.' -ForegroundColor Green
} finally {
    Set-Location $oldLocation
}
