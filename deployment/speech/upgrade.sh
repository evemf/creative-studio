#!/usr/bin/env bash
# Existing private speech service only; real generation before replacement.
set -euo pipefail
cd "$(dirname "$0")"
[[ -f .env ]] || { echo 'Existing speech deployment not found.' >&2; exit 1; }
id="$(docker compose ps -q speech)"
[[ -n "$id" && "$(docker inspect -f '{{.Name}}' "$id")" == /eveliax-speech ]] || { echo 'Wrong speech deployment.' >&2; exit 1; }
old_id="$(docker inspect -f '{{.Image}}' "$id")"
old_ref="$(docker inspect -f '{{.Config.Image}}' "$id")"
backup="eveliax/speech-rollback:$(date -u +%Y%m%d%H%M%S)"
docker image tag "$old_id" "$backup"
docker compose build speech
# The candidate uses the existing models plus the pinned Matxa-TTS file (sha256-checked, added once).
# No corpus, credentials or volumes are replaced.
docker compose run --rm --no-deps -u 10010 --entrypoint python speech -c 'import models; models.fetch_matxa()'
docker compose run --rm --no-deps --entrypoint python speech -m unittest test_voice_quality test_voice_profiles test_matxa_text test_catalan_pronunciation test_speech_slots
docker compose run --rm --no-deps --entrypoint python speech test_contract.py
health() {
  for attempt in $(seq 1 30); do
    if docker compose exec -T speech python -c 'import json,urllib.request; d=json.load(urllib.request.urlopen("http://127.0.0.1:8000/health",timeout=3)); assert d["ok"]' 2>/dev/null; then return 0; fi
    sleep 2
  done
  return 1
}
if docker compose up -d --no-deps --no-build --force-recreate speech && health; then
  echo 'Speech updated; both Catalan voices generated real audio in the candidate.'
else
  echo 'Speech failed readiness; restoring previous image.' >&2
  docker image tag "$old_id" "$old_ref"
  docker compose up -d --no-deps --no-build --force-recreate speech && health || echo "Rollback readiness not confirmed: $backup" >&2
  exit 1
fi
