#!/usr/bin/env bash
set -euo pipefail
ROOT="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
cd "$ROOT/web-dashboard"

if [[ ! -f .env ]]; then
  cp .env.example .env
fi

if [[ ! -d node_modules ]]; then
  npm install
fi

npm run dev
