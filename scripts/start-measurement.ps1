$ErrorActionPreference = "Stop"
$Root = Split-Path -Parent $PSScriptRoot
Set-Location (Join-Path $Root "measurement")

if (-not (Test-Path ".env")) {
  Copy-Item ".env.example" ".env"
  Write-Host "Fichier measurement/.env créé. Générez MEASUREMENT_TOKEN_SECRET et copiez la même valeur dans backend/.env."
}

docker compose up -d --build
docker compose ps
