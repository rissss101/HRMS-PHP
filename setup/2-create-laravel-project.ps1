<#
  Creates hrms-laravel/, connects it to your EXISTING MySQL database, and copies CSS/JS/images from hrms-java.
  Run in a normal PowerShell from the workspace folder:
      powershell -ExecutionPolicy Bypass -File .\setup\2-create-laravel-project.ps1 -DbName hrms_db -DbUser root -DbPass ""
  If your hosting only has PHP 8.2, add:  -LaravelVersion 12
#>
param(
    [string]$DbName = "hrms_db",
    [string]$DbUser = "root",
    [string]$DbPass = "",
    [string]$DbHost = "127.0.0.1",
    [string]$DbPort = "3306",
    [string]$LaravelVersion = ""
)

$ErrorActionPreference = "Stop"
$root = Split-Path -Parent $PSScriptRoot
$app  = Join-Path $root "hrms-laravel"
$java = Join-Path $root "hrms-java"

if (Test-Path $app) {
    Write-Host "hrms-laravel already exists. Delete or rename it first if you want a fresh project." -ForegroundColor Red
    exit 1
}
foreach ($cmd in @("php","composer")) {
    if (-not (Get-Command $cmd -ErrorAction SilentlyContinue)) {
        Write-Host "$cmd not found. Run setup\1-install-php-composer.ps1 and reopen the terminal." -ForegroundColor Red
        exit 1
    }
}

# 1. Create the Laravel project (it starts on SQLite, so your MySQL database is not touched)
$package = if ($LaravelVersion) { "laravel/laravel:^$LaravelVersion" } else { "laravel/laravel" }
Write-Host "`n[1/4] Creating Laravel project ($package) ..." -ForegroundColor Cyan
& composer create-project $package $app --prefer-dist
if ($LASTEXITCODE -ne 0) { Write-Host "composer create-project failed." -ForegroundColor Red; exit 1 }

# 2. Point .env at the existing MySQL database
Write-Host "`n[2/4] Configuring .env for MySQL database '$DbName' ..." -ForegroundColor Cyan
$envFile = Join-Path $app ".env"
$envText = Get-Content $envFile -Raw

function Set-EnvValue([string]$text, [string]$key, [string]$value) {
    $line = "$key=$value"
    $pattern = "(?m)^[ \t]*#?[ \t]*$key=[^\r\n]*"
    if ($text -match $pattern) { return [regex]::Replace($text, $pattern, [System.Text.RegularExpressions.MatchEvaluator]{ param($m) $line }, 1) }
    return $text.TrimEnd() + "`r`n$line`r`n"
}

$settings = [ordered]@{
    "APP_NAME"         = '"HRMS"'
    "APP_TIMEZONE"     = "Asia/Kuala_Lumpur"
    "DB_CONNECTION"    = "mysql"
    "DB_HOST"          = $DbHost
    "DB_PORT"          = $DbPort
    "DB_DATABASE"      = $DbName
    "DB_USERNAME"      = $DbUser
    "DB_PASSWORD"      = $DbPass
    # Use files instead of database tables, so nothing new is created in your existing database
    "SESSION_DRIVER"   = "file"
    "CACHE_STORE"      = "file"
    "QUEUE_CONNECTION" = "sync"
}
foreach ($k in $settings.Keys) { $envText = Set-EnvValue $envText $k $settings[$k] }
Set-Content -Path $envFile -Value $envText -NoNewline

# Laravel reads the timezone from config/app.php; make it follow APP_TIMEZONE if it doesn't already
$appConfig = Join-Path $app "config\app.php"
$cfg = Get-Content $appConfig -Raw
if ($cfg -match "'timezone'\s*=>\s*'UTC'") {
    $cfg = $cfg -replace "'timezone'\s*=>\s*'UTC'", "'timezone' => env('APP_TIMEZONE', 'UTC')"
    Set-Content -Path $appConfig -Value $cfg -NoNewline
}

# 3. Copy static assets from the Java project
Write-Host "`n[3/4] Copying CSS / JS / images from hrms-java ..." -ForegroundColor Cyan
$webRoots = @("src\main\webapp", "WebContent", "web", "WebRoot", "webapp") |
    ForEach-Object { Join-Path $java $_ } | Where-Object { Test-Path $_ }

if (-not $webRoots) {
    Write-Host "  No web folder found in hrms-java yet (paste your Java project first). Skipping." -ForegroundColor Yellow
} else {
    $copied = 0
    foreach ($webRoot in $webRoots) {
        foreach ($folder in @("css","js","images","img","assets","fonts","vendor","plugins","uploads")) {
            $src = Join-Path $webRoot $folder
            if (Test-Path $src) {
                $dest = Join-Path $app "public\$folder"
                Copy-Item -Path $src -Destination $dest -Recurse -Force
                Write-Host "  Copied $src -> public\$folder"
                $copied++
            }
        }
    }
    if ($copied -eq 0) { Write-Host "  No css/js/images folders found. Copy them into hrms-laravel\public manually." -ForegroundColor Yellow }
}

# 4. Test the database connection (read-only)
Write-Host "`n[4/4] Testing database connection ..." -ForegroundColor Cyan
Push-Location $app
& php artisan config:clear | Out-Null
& php artisan db:show
if ($LASTEXITCODE -ne 0) {
    Write-Host "  Could not connect. Check MySQL is running and the DB name/user/password in hrms-laravel\.env" -ForegroundColor Yellow
}
Pop-Location

Write-Host "`nDone. Start the app with:" -ForegroundColor Green
Write-Host "  cd hrms-laravel"
Write-Host "  php artisan serve"
Write-Host "Then open http://localhost:8000"
Write-Host "`nDo NOT run 'php artisan migrate' against your real database yet: AGENTS.md explains why." -ForegroundColor Yellow
