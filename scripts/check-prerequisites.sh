#!/usr/bin/env bash
set -euo pipefail
echo "Vérification des prérequis Moov Connect AI"
php -v | head -n 1
composer -V
node -v
npm -v
flutter --version | head -n 1 || true
docker --version || true
python3 --version
php -m | grep -E '^(pdo_pgsql|pgsql)$' || true
