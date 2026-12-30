$ErrorActionPreference = "Stop"
$Root = Split-Path -Parent $PSScriptRoot

Write-Host "Préparation du socle local Moov Connect AI"
& (Join-Path $PSScriptRoot "check-prerequisites.ps1")
& (Join-Path $PSScriptRoot "start-infra.ps1")

Set-Location (Join-Path $Root "backend")
if (-not (Test-Path ".env")) { Copy-Item ".env.example" ".env" }
composer install
php artisan key:generate
php artisan migrate --seed --force

Set-Location (Join-Path $Root "web-dashboard")
if (-not (Test-Path ".env")) { Copy-Item ".env.example" ".env" }
npm install

Set-Location (Join-Path $Root "mobile")
flutter pub get

Set-Location (Join-Path $Root "measurement")
if (-not (Test-Path ".env")) { Copy-Item ".env.example" ".env" }

Write-Host "Socle préparé. Lancez ensuite start-backend.ps1, start-dashboard.ps1, start-measurement.ps1, puis flutter run dans mobile/."
