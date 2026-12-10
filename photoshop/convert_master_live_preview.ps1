param(
    [ValidateRange(0, 100)]
    [int] $Quality = 96,
    [string] $DesignCode,
    [switch] $RemoveJpeg
)

$ErrorActionPreference = 'Stop'
$previewRoot = [System.IO.Path]::GetFullPath((Join-Path $PSScriptRoot '..\public\images\card-previews'))

if (-not (Test-Path -LiteralPath $previewRoot -PathType Container)) {
    throw "Preview asset folder was not found: $previewRoot"
}

$jpegFiles = Get-ChildItem -LiteralPath $previewRoot -Filter '*.jpg' -File |
    Where-Object {
        $_.Name -match '^CK[A-Z]-\d{3}-(front|back)\.jpg$' -and
        (-not $DesignCode -or $_.Name.StartsWith($DesignCode + '-', [System.StringComparison]::OrdinalIgnoreCase))
    }

if ($jpegFiles.Count -eq 0) {
    throw 'No MASTER preview JPEG files matched the requested design code.'
}

foreach ($jpegFile in $jpegFiles) {
    $webpPath = [System.IO.Path]::ChangeExtension($jpegFile.FullName, '.webp')
    $sourceBase64 = [Convert]::ToBase64String([System.Text.Encoding]::UTF8.GetBytes($jpegFile.FullName))
    $destinationBase64 = [Convert]::ToBase64String([System.Text.Encoding]::UTF8.GetBytes($webpPath))
    $phpCode = '$image = imagecreatefromjpeg(base64_decode("' + $sourceBase64 + '")); if ($image === false) { fwrite(STDERR, "Could not read JPEG."); exit(1); } if (!imagewebp($image, base64_decode("' + $destinationBase64 + '"), ' + $Quality + ')) { imagedestroy($image); fwrite(STDERR, "Could not write WebP."); exit(1); } imagedestroy($image);'

    & php -r $phpCode
    if ($LASTEXITCODE -ne 0) {
        throw "WebP conversion failed for $($jpegFile.Name)."
    }

    $webpFile = Get-Item -LiteralPath $webpPath
    if ($webpFile.Length -le 0) {
        throw "WebP conversion produced an empty file for $($jpegFile.Name)."
    }
}

if ($RemoveJpeg) {
    foreach ($jpegFile in $jpegFiles) {
        $webpPath = [System.IO.Path]::ChangeExtension($jpegFile.FullName, '.webp')
        if ((Test-Path -LiteralPath $webpPath -PathType Leaf) -and (Get-Item -LiteralPath $webpPath).Length -gt 0) {
            Remove-Item -LiteralPath $jpegFile.FullName -Force
        }
    }
}

Write-Output "Converted $($jpegFiles.Count) MASTER preview images to WebP at quality $Quality."
