$ErrorActionPreference = "Stop"
$Root = Split-Path -Parent $PSScriptRoot
Set-Location (Join-Path $Root "infra")

if (-not (Test-Path ".env")) {
    Copy-Item ".env.example" ".env"
    Write-Host "Fichier infra/.env créé depuis .env.example. Changez le mot de passe local si besoin."
}

docker compose up -d
docker compose ps
docker compose exec postgres pg_isready -U moov -d moov_connect
