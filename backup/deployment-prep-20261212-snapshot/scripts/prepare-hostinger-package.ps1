$ErrorActionPreference = 'Stop'

$root = 'C:\Users\jeric\Desktop\hhh\htdocs\smart-campus'
$output = Join-Path $env:TEMP 'smart-campus-hostinger-deployment.zip'
if (Test-Path $output) { Remove-Item -LiteralPath $output -Force }

$exclude = @(
    '.env',
    '.env.*',
    '.git',
    'backup',
    'runtime',
    'debug.log',
    'ib_logfile0',
    'ib_logfile1',
    'ibdata1',
    'database',
    'scripts',
    'vendor'
)

$staging = Join-Path $env:TEMP 'smart-campus-hostinger-staging'
if (Test-Path $staging) { Remove-Item -LiteralPath $staging -Recurse -Force }
New-Item -ItemType Directory -Path $staging | Out-Null

$files = Get-ChildItem -LiteralPath $root -Recurse -File | Where-Object {
    $relative = $_.FullName.Substring($root.Length).TrimStart('\')
    $blocked = $false
    foreach ($item in $exclude) {
        if ($relative -eq $item -or $relative.StartsWith($item + '\') -or $relative.StartsWith('.env.') -or $_.Name -eq '.env') {
            $blocked = $true
            break
        }
    }
    -not $blocked
}

foreach ($file in $files) {
    $relative = $file.FullName.Substring($root.Length).TrimStart('\')
    $target = Join-Path $staging $relative
    $targetDirectory = Split-Path -Parent $target
    if (-not (Test-Path $targetDirectory)) { New-Item -ItemType Directory -Path $targetDirectory -Force | Out-Null }
    Copy-Item -LiteralPath $file.FullName -Destination $target -Force
}

# scripts/deployment-readiness.php is intentionally kept outside this package.
# Run it in the source workspace only and upload no deployment SQL or backup files.
Compress-Archive -Path (Join-Path $staging '*') -DestinationPath $output -Force
Remove-Item -LiteralPath $staging -Recurse -Force
Write-Output $output
