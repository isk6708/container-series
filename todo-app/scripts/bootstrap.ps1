<#
.SYNOPSIS
  Stage A: turn this folder into a runnable Laravel 12 Todo app (SQLite) on Windows.

.DESCRIPTION
  The repo only stores OUR files (auth, todos, Docker, Kubernetes, CI).
  This script downloads the standard Laravel skeleton with Composer and copies in
  every skeleton file that we don't already have - our files always win.
  Then it prepares SQLite, runs migrations and the test suite.

  Requires: PHP 8.2+ (pdo_sqlite, pdo_mysql, mbstring, openssl, fileinfo, zip) and Composer,
  e.g. from Laragon.  Run from anywhere:
      PS> .\todo-app\scripts\bootstrap.ps1
#>
$ErrorActionPreference = "Stop"
$AppDir = Split-Path -Parent $PSScriptRoot
$Skel   = Join-Path $env:TEMP "laravel-skeleton-todo-lab"

function Step($msg) { Write-Host "`n== $msg ==" -ForegroundColor Cyan }

Step "Checking PHP and Composer"
php -v | Select-Object -First 1
composer --version
$mods = php -m
foreach ($m in "pdo_sqlite","pdo_mysql","mbstring","openssl","fileinfo") {
    if ($mods -notcontains $m) { Write-Warning "PHP extension '$m' is not enabled - enable it in php.ini (Laragon: Menu > PHP > Extensions)" }
}

if (Test-Path (Join-Path $AppDir "artisan")) {
    Step "Laravel skeleton already present - skipping download"
} else {
    Step "Downloading the Laravel 12 skeleton (composer create-project)"
    if (Test-Path $Skel) { Remove-Item -Recurse -Force $Skel }
    composer create-project "laravel/laravel:^12.0" $Skel --prefer-dist --no-interaction
    if ($LASTEXITCODE -ne 0) { throw "composer create-project failed" }

    Step "Merging skeleton files (existing Todo Lab files are kept)"
    # /XC /XN /XO = skip files that already exist, so only missing files are copied
    robocopy $Skel $AppDir /E /XC /XN /XO /NFL /NDL /NJH /NJS /NP | Out-Null
    if ($LASTEXITCODE -ge 8) { throw "robocopy failed with exit code $LASTEXITCODE" }
    Remove-Item -Recurse -Force $Skel
}

Push-Location $AppDir
try {
    Step "Refreshing the autoloader"
    composer dump-autoload
    if ($LASTEXITCODE -ne 0) { throw "composer dump-autoload failed" }

    Step "Configuring .env for local development (SQLite, port 8126)"
    if (-not (Test-Path ".env")) { Copy-Item ".env.example" ".env"; php artisan key:generate }
    (Get-Content ".env") `
        -replace '^APP_NAME=.*', 'APP_NAME="Todo Lab"' `
        -replace '^APP_URL=.*',  'APP_URL=http://localhost:8126' |
        Set-Content ".env"
    if (-not (Test-Path "database\database.sqlite")) { New-Item "database\database.sqlite" -ItemType File | Out-Null }

    Step "Running migrations (users, sessions, cache, jobs, todos)"
    php artisan migrate --force

    Step "Creating .env.docker for Stage B (docker compose)"
    if (-not (Test-Path ".env.docker")) {
        $key = (php artisan key:generate --show).Trim()
        (Get-Content "docker-env.example") -replace '^APP_KEY=.*', "APP_KEY=$key" | Set-Content ".env.docker"
        Write-Host "Wrote .env.docker (APP_KEY generated)"
    }

    Step "Running the test suite"
    php artisan test
    if ($LASTEXITCODE -ne 0) { throw "Tests failed" }

    Write-Host "`nReady! Start the dev server with:" -ForegroundColor Green
    Write-Host "   cd $AppDir"
    Write-Host "   php -S localhost:8126 -t public dev-router.php"
    Write-Host "Then open http://localhost:8126 and register a user."
}
finally {
    Pop-Location
}
