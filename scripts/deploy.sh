#!/usr/bin/env bash
set -euo pipefail
cd "$(dirname "$0")/.."
[[ $(git branch --show-current) == production ]] || { echo 'Se requiere rama production'; exit 1; }
[[ -f .env ]] || { echo 'Ejecuta python3 scripts/setup.py primero'; exit 1; }
git diff --quiet && git diff --cached --quiet || { echo 'Cambios locales: abortado'; exit 1; }
git pull --ff-only origin production
docker compose -f compose.yaml -f compose.production.yaml config --quiet
docker compose -f compose.yaml -f compose.production.yaml up -d --build
docker compose -f compose.yaml -f compose.production.yaml ps -a
