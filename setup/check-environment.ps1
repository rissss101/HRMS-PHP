<#
  Checks that PHP, the PHP extensions Laravel needs, Composer and MySQL are ready.
      powershell -ExecutionPolicy Bypass -File .\setup\check-environment.ps1
#>
$ok = $true

function Pass($msg) { Write-Host "  [OK]   $msg" -ForegroundColor Green }
function Fail($msg) { Write-Host "  [FAIL] $msg" -ForegroundColor Red; $script:ok = $false }
function Warn($msg) { Write-Host "  [WARN] $msg" -ForegroundColor Yellow }

Write-Host "`nPHP" -ForegroundColor Cyan
$php = Get-Command php -ErrorAction SilentlyContinue
if (-not $php) {
    Fail "php not found on PATH. Run setup\1-install-php-composer.ps1 and reopen the terminal."
} else {
    $ver = (& php -r "echo PHP_VERSION;")
    Pass "PHP $ver at $($php.Source)"
    if ([version]($ver -replace '[^0-9.].*$','') -lt [version]"8.2") {
        Fail "PHP $ver is too old for current Laravel (needs 8.2+)."
    }
    $all = Get-Command php -All -ErrorAction SilentlyContinue
    if ($all.Count -gt 1) {
        Warn "Several php.exe found on PATH (the first one is used):"
        $all | ForEach-Object { Write-Host "         $($_.Source)" }
    }

    Write-Host "`nPHP extensions" -ForegroundColor Cyan
    $mods = (& php -m) | ForEach-Object { $_.Trim().ToLower() }
    foreach ($ext in @("pdo_mysql","mbstring","openssl","fileinfo","tokenizer","xml","ctype","curl","zip","bcmath")) {
        if ($mods -contains $ext) { Pass $ext } else { Fail "$ext missing (enable it in php.ini: extension=$ext)" }
    }
    $ini = (& php -r "echo php_ini_loaded_file();")
    Write-Host "  php.ini: $ini"
}

Write-Host "`nComposer" -ForegroundColor Cyan
if (Get-Command composer -ErrorAction SilentlyContinue) {
    Pass ((& composer --version 2>$null) | Select-Object -First 1)
} else {
    Fail "composer not found. Re-run setup\1-install-php-composer.ps1 or install from https://getcomposer.org"
}

Write-Host "`nMySQL (port 3306)" -ForegroundColor Cyan
try {
    $tcp = New-Object System.Net.Sockets.TcpClient
    $tcp.Connect("127.0.0.1", 3306)
    $tcp.Close()
    Pass "MySQL is listening on 127.0.0.1:3306"
} catch {
    Fail "Nothing on 127.0.0.1:3306. Start MySQL (e.g. XAMPP Control Panel > MySQL > Start)."
}

Write-Host ""
if ($ok) {
    Write-Host "All good. Next: setup\2-create-laravel-project.ps1" -ForegroundColor Green
} else {
    Write-Host "Fix the [FAIL] items above, reopen the terminal, and run this check again." -ForegroundColor Red
}
