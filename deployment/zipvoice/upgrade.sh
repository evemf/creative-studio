#!/usr/bin/env bash
# Run only on the already provisioned, authorized Contabo host.
# Preserve existing credentials, model volumes and personal corpus. No GPU or provider calls.
set -euo pipefail
cd "$(dirname "$0")"
command -v docker >/dev/null
[[ -f .env ]] || { echo "Existing deployment .env not found; refusing to provision a new service." >&2; exit 1; }
id="$(docker compose ps -q zipvoice)"
[[ -n "$id" ]] || { echo "Existing ZipVoice service not found in this Compose project." >&2; exit 1; }
[[ "$(docker inspect -f '{{.Name}}' "$id")" == /eveliax-zipvoice ]] || { echo "Wrong deployment; refusing to recreate it." >&2; exit 1; }
old_id="$(docker inspect -f '{{.Image}}' "$id")"
old_ref="$(docker inspect -f '{{.Config.Image}}' "$id")"
backup="eveliax/zipvoice-rollback:$(date -u +%Y%m%d%H%M%S)"
docker image tag "$old_id" "$backup"
echo "Previous image preserved as $backup"
# Building and running the offline contract must pass before stopping the live service.
docker compose build zipvoice
docker compose run --rm --no-deps --entrypoint python zipvoice -m unittest test_audio_io test_runtime_limits test_clone_contract
health() {
  local required="$1"
  for attempt in $(seq 1 30); do
    if docker compose exec -T zipvoice python -c 'import json,os,sys,urllib.request; req=urllib.request.Request("http://127.0.0.1:8000/health",headers={"Authorization":"Bearer "+os.environ["ZIPVOICE_TOKEN"]}); d=json.load(urllib.request.urlopen(req,timeout=3)); assert d["ok"] and (sys.argv[1]!="pcm-v1" or d.get("audio_protocol")=="pcm-v1")' "$required" 2>/dev/null; then
      return 0
    fi
    sleep 2
  done
  return 1
}
if docker compose up -d --no-deps --no-build --force-recreate zipvoice && health pcm-v1; then
  echo "Updated private ZipVoice service advertises pcm-v1. No model or corpus changes."
  echo "Readiness is not real inference; run the Catalan model evaluations in the platform."
else
  echo "New image failed readiness; restoring previous image." >&2
  docker compose logs --tail=40 zipvoice >&2 || true
  docker image tag "$old_id" "$old_ref"
  if docker compose up -d --no-deps --no-build --force-recreate zipvoice && health previous; then
    echo "Previous image restored." >&2
  else
    echo "Rollback readiness failed; inspect Compose status and logs. Backup image: $backup" >&2
  fi
  exit 1
fi
