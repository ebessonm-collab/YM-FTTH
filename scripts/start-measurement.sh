#!/usr/bin/env bash
set -euo pipefail
ROOT="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
cd "$ROOT/measurement"

if [[ ! -f .env ]]; then
  cp .env.example .env
  echo "Fichier measurement/.env créé. Générez MEASUREMENT_TOKEN_SECRET et copiez la même valeur dans backend/.env."
fi

docker compose up -d --build
docker compose ps
