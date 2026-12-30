#!/usr/bin/env bash
set -euo pipefail
ROOT="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
cd "$ROOT/backend"

if [[ ! -f .env ]]; then
  cp .env.example .env
  php artisan key:generate
fi

php artisan serve --host=127.0.0.1 --port=8000
