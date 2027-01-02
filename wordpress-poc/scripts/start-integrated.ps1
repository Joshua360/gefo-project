#Requires -Version 5.1
# GEF F06 local integrated start. Use the browser at http://localhost:8075 only.
# No volume or database deletion. This script may start a local Laravel development server.
param(
    [switch]$DoNotStartLaravel
)
$ErrorActionPreference = 'Stop'
$oldLocation = (Get-Location).Path
$wordpressRoot = (Resolve-Path (Join-Path $PSScriptRoot '..')).Path
$laravelRoot = (Resolve-Path (Join-Path $wordpressRoot '..')).Path
$composeArgs = @('-f', 'compose.yaml', '-f', 'compose.gateway.yaml', '-f', 'compose.integrated.yaml')
$stateDir = Join-Path $env:LOCALAPPDATA 'GEF-F06-Local'
$pidFile = Join-Path $stateDir 'laravel.pid'

try {
    Set-Location $wordpressRoot
    if (-not (Get-Command docker -ErrorAction SilentlyContinue)) {
        throw 'Docker is not installed or not on PATH. Open Docker Desktop first.'
    }

    & docker info *> $null
    if ($LASTEXITCODE -ne 0) {
        throw 'Docker Desktop is not running. Start Docker Desktop and run this command again.'
    }

    # Check the merged Compose configuration before changing containers.
    $configJson = & docker compose @composeArgs config --format json
    if ($LASTEXITCODE -ne 0) {
        throw 'Compose config failed. Docker Compose 2.24.4+ is required for !override. Update Docker Desktop.'
    }
    $config = $configJson | ConvertFrom-Json
    if ($null -ne $config.services.wordpress.ports -and @($config.services.wordpress.ports).Count -gt 0) {
        throw 'WordPress still publishes a host port. The 8090 override has not taken effect; no services were started.'
    }
    $gatewayBindings = @($config.services.gateway.ports)
    $has8075 = @($gatewayBindings | Where-Object { $_.published -eq '8075' -or $_.published -eq 8075 }).Count -gt 0
    if (-not $has8075) {
        throw 'Gateway port 8075 is not published. Check compose.gateway.yaml and GEF_GATEWAY_PORT in .env.'
    }

    # The gateway connects to Laravel on the Windows host at host.docker.internal:8000.
    # Loopback-only Laravel cannot be reached from a Docker container.
    $listeners = @(Get-NetTCPConnection -State Listen -LocalPort 8000 -ErrorAction SilentlyContinue)
    if ($listeners.Count -gt 0) {
        $accessibleBinding = @($listeners | Where-Object { $_.LocalAddress -notin @('127.0.0.1', '::1') }).Count -gt 0
        if (-not $accessibleBinding) {
            throw 'Laravel port 8000 is already bound to 127.0.0.1 only. Stop the old Laravel terminal with Ctrl+C, then rerun this script.'
        }
        Write-Host 'Using Laravel already listening on port 8000.' -ForegroundColor Cyan
    } elseif (-not $DoNotStartLaravel) {
        $php = Get-Command php -ErrorAction Stop
        New-Item -ItemType Directory -Path $stateDir -Force | Out-Null
        $stdout = Join-Path $stateDir 'laravel.stdout.log'
        $stderr = Join-Path $stateDir 'laravel.stderr.log'
        $process = Start-Process -FilePath $php.Source `
            -ArgumentList @('artisan', 'serve', '--host=0.0.0.0', '--port=8000') `
            -WorkingDirectory $laravelRoot `
            -PassThru -RedirectStandardOutput $stdout -RedirectStandardError $stderr
        Set-Content -LiteralPath $pidFile -Value ([string]$process.Id) -Encoding ascii
        Start-Sleep -Seconds 2
        $process.Refresh()
        if ($process.HasExited) {
            throw "Laravel exited unexpectedly. Inspect $stdout and $stderr."
        }
        Write-Host "Started local Laravel backend on port 8000 (PID $($process.Id))." -ForegroundColor Cyan
    } else {
        Write-Warning 'Laravel was not started; /platform will require a separately running Laravel server.'
    }

    & docker compose @composeArgs up -d --force-recreate wordpress gateway
    if ($LASTEXITCODE -ne 0) { throw 'Docker Compose could not start the integrated services.' }
    & docker compose @composeArgs ps

    Write-Host ''
    Write-Host 'Use these integrated URLs:' -ForegroundColor Green
    Write-Host '  Portal:     http://localhost:8075/portal/'
    Write-Host '  CMS admin:  http://localhost:8075/portal/wp-admin/'
    Write-Host '  Platform:   http://localhost:8075/platform'
    Write-Host '  Check:      .\scripts\check-stage1-routing.ps1'
    Write-Host 'The WordPress container stays running privately; port 8090 is not published.'
} finally {
    Set-Location $oldLocation
}
