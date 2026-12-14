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
# Docker reports Started before Uvicorn is listening. Keep the existing
# models and container; wait for authenticated readiness with a bounded timeout.
ready=0
for attempt in $(seq 1 30); do
  if docker compose exec -T zipvoice python -c 'import os, urllib.request; req=urllib.request.Request("http://127.0.0.1:8000/health",headers={"Authorization":"Bearer "+os.environ["ZIPVOICE_TOKEN"]}); print(urllib.request.urlopen(req,timeout=3).read().decode())' 2>/dev/null; then
    ready=1
    break
  fi
  sleep 2
done
if [[ "$ready" != 1 ]]; then
  echo "ZipVoice no responde: consulta el estado y los logs del contenedor." >&2
  docker compose ps zipvoice >&2
  docker compose logs --tail=60 zipvoice >&2
  exit 1
fi
echo "Files available. This is NOT a successful inference. Run acceptance.py with an authorized voice reference."
