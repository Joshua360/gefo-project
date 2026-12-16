# Run once in the Laravel repository root: .\docker\setup.ps1
$ErrorActionPreference = 'Stop'
$projectRoot = Split-Path -Parent $PSScriptRoot
$examplePath = Join-Path $projectRoot '.env.docker.example'
$destinationPath = Join-Path $projectRoot '.env.docker'

if (Test-Path -LiteralPath $destinationPath) {
    Write-Host '.env.docker already exists; preserving your existing credentials.'
    exit 0
}
if (-not (Test-Path -LiteralPath $examplePath)) {
    throw 'Missing .env.docker.example in the Laravel root.'
}

$keyBytes = New-Object 'System.Byte[]' 32
$passwordBytes = New-Object 'System.Byte[]' 24
$rng = [System.Security.Cryptography.RandomNumberGenerator]::Create()
try {
    $rng.GetBytes($keyBytes)
    $rng.GetBytes($passwordBytes)
}
finally {
    $rng.Dispose()
}
$key = 'base64:' + [Convert]::ToBase64String($keyBytes)
$password = -join ($passwordBytes | ForEach-Object { $_.ToString('x2') })

$content = [System.IO.File]::ReadAllText($examplePath)
$content = $content.Replace('APP_KEY=GENERATE_ME', "APP_KEY=$key")
$content = $content.Replace('DB_PASSWORD=GENERATE_ME', "DB_PASSWORD=$password")
$utf8NoBom = [System.Text.UTF8Encoding]::new($false)
[System.IO.File]::WriteAllText($destinationPath, $content, $utf8NoBom)
Write-Host 'Created .env.docker with a random Laravel application key and PostgreSQL password.'
Write-Host 'Keep this file private and do not commit it to Git.'
