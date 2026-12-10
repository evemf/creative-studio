#!/usr/bin/env bash
# Explicitly invoked on the existing authorized host; never provisions paid hardware.
set -euo pipefail
cd "$(dirname "$0")"
command -v docker >/dev/null
docker network inspect eveliax-ai >/dev/null
umask 077
if [[ ! -f .env ]]; then
  printf 'ZIPVOICE_TOKEN=%s\n' "$(openssl rand -hex 32)" > .env
fi
docker compose build zipvoice provision
docker compose --profile setup run --rm --no-deps provision
docker compose up -d zipvoice
docker compose exec -T zipvoice python -c 'import os, urllib.request; req=urllib.request.Request("http://127.0.0.1:8000/health",headers={"Authorization":"Bearer "+os.environ["ZIPVOICE_TOKEN"]}); print(urllib.request.urlopen(req,timeout=10).read().decode())'
echo "Files available. This is NOT a successful inference. Run acceptance.py with an authorized voice reference."
