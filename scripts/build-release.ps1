param(
    [switch]$StageOnly
)

$ErrorActionPreference = "Stop"

$Root = Split-Path -Parent (Split-Path -Parent $MyInvocation.MyCommand.Path)
Set-Location $Root

$VersionLine = Select-String -Path "agenttoll.php" -Pattern "Version:\s*([0-9A-Za-z.\-]+)" | Select-Object -First 1
if (-not $VersionLine) {
    throw "Could not determine plugin version from agenttoll.php"
}
$Version = $VersionLine.Matches[0].Groups[1].Value

$DistDir = Join-Path $Root "build"
$StageDir = Join-Path $DistDir "agenttoll"
$ZipPath = Join-Path $Root "agenttoll-$Version.zip"

if (Test-Path $DistDir) { Remove-Item -Recurse -Force $DistDir }
if (-not $StageOnly -and (Test-Path $ZipPath)) { Remove-Item -Force $ZipPath }

New-Item -ItemType Directory -Force -Path $StageDir | Out-Null

$IgnorePatterns = Get-Content ".distignore" | ForEach-Object { $_.Trim() } | Where-Object { $_ -and -not $_.StartsWith("#") }
$IgnorePatterns += "dist"

Get-ChildItem -Force $Root | ForEach-Object {
    $name = $_.Name
    $skip = $false
    foreach ($pat in $IgnorePatterns) {
        if ($name -like $pat) {
            $skip = $true
            break
        }
    }
    if (-not $skip) {
        Copy-Item -Recurse -Force $_.FullName (Join-Path $StageDir $name)
    }
}

Get-ChildItem -Recurse -Force $StageDir | Where-Object {
    $n = $_.Name
    $n -like ".env*" -or $n -like "*.sqlite" -or $n -like "*.db" -or $n -eq "node_modules" -or $n -eq "payai_e2e_server.php"
} | Remove-Item -Recurse -Force -ErrorAction SilentlyContinue

if (-not $StageOnly) {
    # Build POSIX-compatible ZIP with forward-slash entry paths so Linux WordPress / unzip extracts cleanly.
    Add-Type -AssemblyName System.IO.Compression
    Add-Type -AssemblyName System.IO.Compression.FileSystem
    $zip = [System.IO.Compression.ZipFile]::Open($ZipPath, [System.IO.Compression.ZipArchiveMode]::Create)
    try {
        $baseLen = $DistDir.Length + 1
        Get-ChildItem -Recurse -File $StageDir | ForEach-Object {
            $entryName = $_.FullName.Substring($baseLen).Replace('\', '/')
            [System.IO.Compression.ZipFileExtensions]::CreateEntryFromFile(
                $zip,
                $_.FullName,
                $entryName,
                [System.IO.Compression.CompressionLevel]::Optimal
            ) | Out-Null
        }
    } finally {
        $zip.Dispose()
    }
    Remove-Item -Recurse -Force $DistDir
    Write-Host "Built $ZipPath"
} else {
    Write-Host "Staged $StageDir"
}
