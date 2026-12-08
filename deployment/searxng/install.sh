#!/usr/bin/env bash
set -euo pipefail
cd "$(dirname "$0")"
: "${SEARXNG_IMAGE:?Export SEARXNG_IMAGE with a reviewed version or digest first}"
command -v docker >/dev/null
command -v openssl >/dev/null
umask 077
if [[ ! -f settings.yml ]]; then
  sed "s/REPLACE_WITH_RANDOM_SECRET/$(openssl rand -hex 32)/" settings.example.yml > settings.yml
fi
docker compose config --quiet
docker compose up -d
for i in {1..30}; do
  if curl -fsS --max-time 5 'http://127.0.0.1:8080/search?q=Barcelona&format=json' | python3 -c 'import json,sys; d=json.load(sys.stdin); assert isinstance(d.get("results"),list) and d["results"]'; then
    echo 'SearXNG: búsqueda real con resultados'; exit 0
  fi
  sleep 3
done
echo 'SearXNG: no se ha verificado una búsqueda real' >&2
exit 1
