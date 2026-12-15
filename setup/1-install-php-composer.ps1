<#
  Installs PHP + Composer on Windows using php.new (the official installer linked from the Laravel docs).
  Run in PowerShell AS ADMINISTRATOR:
      powershell -ExecutionPolicy Bypass -File .\setup\1-install-php-composer.ps1
  To match your hosting's PHP version (recommended):
      powershell -ExecutionPolicy Bypass -File .\setup\1-install-php-composer.ps1 -PhpVersion 8.3
#>
param(
    [string]$PhpVersion = "8.4"
)

$ErrorActionPreference = "Stop"

$isAdmin = ([Security.Principal.WindowsPrincipal][Security.Principal.WindowsIdentity]::GetCurrent()).IsInRole(
    [Security.Principal.WindowsBuiltInRole]::Administrator)
if (-not $isAdmin) {
    Write-Host "Please run this script in PowerShell opened as Administrator." -ForegroundColor Red
    exit 1
}

Write-Host "Installing PHP $PhpVersion and Composer via php.new ..." -ForegroundColor Cyan

Set-ExecutionPolicy Bypass -Scope Process -Force
[System.Net.ServicePointManager]::SecurityProtocol = [System.Net.ServicePointManager]::SecurityProtocol -bor 3072
Invoke-Expression ((New-Object System.Net.WebClient).DownloadString("https://php.new/install/windows/$PhpVersion"))

Write-Host ""
Write-Host "Done." -ForegroundColor Green
Write-Host "1. Close ALL terminals and VS Code, then reopen them (so PATH is refreshed)."
Write-Host "2. Run:  powershell -ExecutionPolicy Bypass -File .\setup\check-environment.ps1"
Write-Host ""
Write-Host "If 'php -v' still shows XAMPP's PHP, remove C:\xampp\php from your PATH" -ForegroundColor Yellow
Write-Host "(Start > 'Edit environment variables for your account' > Path)." -ForegroundColor Yellow
