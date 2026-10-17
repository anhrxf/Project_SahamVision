param()
$ProjectRoot = $PSScriptRoot
$OutputDir   = Split-Path $ProjectRoot -Parent
$ZipName     = "sahamvision-pro-source-" + (Get-Date -Format 'yyyyMMdd-HHmm') + ".zip"
$ZipPath     = Join-Path $OutputDir $ZipName

$Exclude = @(
    ".git",
    "vendor",
    "node_modules",
    "storage\app",
    "storage\framework\cache",
    "storage\framework\sessions",
    "storage\framework\testing",
    "storage\framework\views",
    "storage\logs",
    "public\build",
    "public\hot",
    ".phpunit.result.cache",
    "export-clean.ps1"
)

Write-Host ""
Write-Host "================================================================"
Write-Host "  SahamVision Pro - Export Source Code Bersih"
Write-Host "================================================================"
Write-Host ""
Write-Host ("  Sumber  : " + $ProjectRoot)
Write-Host ("  Output  : " + $ZipPath)
Write-Host ""

$AllFiles = Get-ChildItem -Path $ProjectRoot -Recurse -File | Where-Object {
    $RelPath = $_.FullName.Substring($ProjectRoot.Length + 1)
    $Skip = $false
    foreach ($ex in $Exclude) {
        if ($RelPath.StartsWith($ex, [System.StringComparison]::OrdinalIgnoreCase)) {
            $Skip = $true
            break
        }
    }
    -not $Skip
}

Write-Host ("  Total file yang akan dipaketkan: " + $AllFiles.Count)
Write-Host ""

if (Test-Path $ZipPath) { Remove-Item $ZipPath -Force }

Add-Type -AssemblyName System.IO.Compression.FileSystem
$ZipStream = [System.IO.Compression.ZipFile]::Open($ZipPath, 'Create')

foreach ($File in $AllFiles) {
    $EntryName = $File.FullName.Substring($ProjectRoot.Length + 1)
    [System.IO.Compression.ZipFileExtensions]::CreateEntryFromFile(
        $ZipStream,
        $File.FullName,
        $EntryName,
        [System.IO.Compression.CompressionLevel]::Optimal
    ) | Out-Null
}

$ZipStream.Dispose()

$SizeMB = [Math]::Round((Get-Item $ZipPath).Length / 1MB, 2)

Write-Host "================================================================"
Write-Host "  SELESAI! File ZIP dibuat:"
Write-Host ("  " + $ZipPath)
Write-Host ("  Ukuran: " + $SizeMB + " MB")
Write-Host "================================================================"
Write-Host ""
Write-Host "  Cara restore di mesin lain:"
Write-Host "  1. Ekstrak ZIP"
Write-Host "  2. Copy .env.example ke .env"
Write-Host "  3. composer install"
Write-Host "  4. php artisan key:generate"
Write-Host "  5. php artisan migrate --seed"
Write-Host "  6. php artisan serve"
Write-Host ""
