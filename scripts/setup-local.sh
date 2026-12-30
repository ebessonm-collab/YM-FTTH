#!/usr/bin/env bash
set -euo pipefail
ROOT="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"

echo "Préparation du socle local Moov Connect AI"
"$ROOT/scripts/check-prerequisites.sh"
"$ROOT/scripts/start-infra.sh"

cd "$ROOT/backend"
[[ -f .env ]] || cp .env.example .env
composer install
php artisan key:generate
php artisan migrate --seed --force

cd "$ROOT/web-dashboard"
[[ -f .env ]] || cp .env.example .env
npm install

cd "$ROOT/mobile"
flutter pub get

cd "$ROOT/measurement"
[[ -f .env ]] || cp .env.example .env

echo "Socle préparé. Lancez ensuite start-backend.sh, start-dashboard.sh, start-measurement.sh, puis flutter run dans mobile/."
