#!/usr/bin/env bash
set -euo pipefail
cd "$(dirname "$0")"
command -v docker >/dev/null || { echo 'Instala Docker con Compose v2 antes de continuar.' >&2; exit 1; }
docker compose version
python3 scripts/setup.py
docker compose config --quiet
docker compose up -d --build
docker compose ps
