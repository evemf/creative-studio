#!/usr/bin/env bash
set -euo pipefail
if [[ ! -f .env ]]; then echo 'Copia .env.example a .env y configura secretos'; exit 1; fi
set -a; source .env; set +a
exec uvicorn studio.main:app --host 127.0.0.1 --port 8095
