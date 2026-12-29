# Local-only, read-only gateway acceptance test. PowerShell 5.1+.
param([int]$Port = 8075)
$ErrorActionPreference = 'Continue'
$origin = "http://localhost:$Port"
$checks = @(
    @{Label='WordPress home'; Path='/portal/'},
    @{Label='WordPress About'; Path='/portal/about/'},
    @{Label='WordPress REST'; Path='/portal/wp-json/'},
    @{Label='WordPress CMS entry'; Path='/cms/admin'},
    @{Label='Laravel Platform'; Path='/platform'}
)

Write-Host "GEF F06 local routing checks at $origin" -ForegroundColor Cyan
Write-Host 'No files, databases or settings will be changed.'
foreach ($item in $checks) {
    $url = $origin + $item.Path
    try {
        $response = Invoke-WebRequest -Uri $url -UseBasicParsing -TimeoutSec 15 -MaximumRedirection 5
        $final = $url
        if ($response.BaseResponse -and $response.BaseResponse.ResponseUri) {
            $final = $response.BaseResponse.ResponseUri.AbsoluteUri
        } elseif ($response.BaseResponse -and $response.BaseResponse.RequestMessage) {
            $final = $response.BaseResponse.RequestMessage.RequestUri.AbsoluteUri
        }
        if ($final -match '^https?://(?:localhost|127\.0\.0\.1):8090(?:/|$)') {
            Write-Host "WARN $($item.Label): redirected to direct WordPress $final" -ForegroundColor Yellow
        } else {
            Write-Host "PASS $($item.Label): HTTP $([int]$response.StatusCode) $final" -ForegroundColor Green
        }
    } catch {
        $status = ''
        if ($_.Exception.Response) {
            try { $status = [int]$_.Exception.Response.StatusCode } catch {}
        }
        if ($item.Path -eq '/platform') {
            Write-Host "CHECK $($item.Label): ${status} $($_.Exception.Message)" -ForegroundColor Yellow
            Write-Host '    Ensure Laravel is running and reachable from Docker (see guide).'
        } else {
            Write-Host "FAIL $($item.Label): ${status} $($_.Exception.Message)" -ForegroundColor Red
        }
    }
}
Write-Host 'Then verify an authenticated WP login, one Gutenberg Update, media and a Laravel login in your browser.'
