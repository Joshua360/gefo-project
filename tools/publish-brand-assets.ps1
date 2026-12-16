$ErrorActionPreference = 'Stop'
$root = Split-Path -Parent $PSScriptRoot
$source = Join-Path $root 'img'
$destination = Join-Path $root 'public\img'
if (-not (Test-Path -LiteralPath $source -PathType Container)) { throw "Missing image source folder: $source" }
New-Item -ItemType Directory -Path $destination -Force | Out-Null
$names = @('gef.png','favicon.png','homepagebanner.avif','homebannerimage.avif','climate-action.jpg','climate-action2.jpg','environmental-kniwledge.jpg','landrestoration.jpg','portfolio.jpg','solarpwer.jpg','stories.jpg','sustainability.jpg','watermangt.jpg')
foreach ($name in $names) {
    $file = Join-Path $source $name
    if (Test-Path -LiteralPath $file -PathType Leaf) {
        Copy-Item -LiteralPath $file -Destination (Join-Path $destination $name) -Force
        Write-Host "Published $name"
    } else { Write-Warning "Missing $name; the portal uses its existing fallback artwork where applicable." }
}
