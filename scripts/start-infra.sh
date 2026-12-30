#!/usr/bin/env bash
set -euo pipefail
ROOT="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
cd "$ROOT/infra"

if [[ ! -f .env ]]; then
  cp .env.example .env
  echo "Fichier infra/.env créé depuis .env.example. Changez le mot de passe local si besoin."
fi

docker compose up -d
docker compose ps
docker compose exec postgres pg_isready -U moov -d moov_connect
