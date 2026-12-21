#!/usr/bin/env bash
# Idempotent install of the CPU speech service on the Contabo host. Safe to re-run.
#   sudo bash deployment/speech/install.sh
set -euo pipefail
cd "$(dirname "$0")"
command -v docker >/dev/null || { echo "Docker no instalado" >&2; exit 1; }
docker network inspect eveliax-ai >/dev/null 2>&1 || docker network create eveliax-ai >/dev/null
umask 077
if [[ ! -f .env ]]; then
  printf 'SPEECH_TOKEN=%s\nWHISPER_MODEL=small\n' "$(openssl rand -hex 32)" > .env
  echo "Token generado en deployment/speech/.env (no se muestra)."
fi
docker compose build --pull
# Models into the named volume (checksums verified by models.py); writable only for this step.
docker compose run --rm --no-deps -u 10010 --entrypoint python -e MODELS_DIR=/models -e PYTHONDONTWRITEBYTECODE=1 speech -c "import models; [models.fetch_voice(v) for v in models.VOICES]; models.fetch_matxa(); models.fetch_whisper(__import__('os').environ.get('WHISPER_MODEL','small')); print('models ready')" \
  || { echo "Si el volumen es de root: docker run --rm -v speech_speech-models:/m alpine chown -R 10010 /m"; exit 1; }
docker compose up -d
for i in {1..40}; do
  if docker compose exec -T speech python -c "import urllib.request;urllib.request.urlopen('http://127.0.0.1:8000/health',timeout=8)" 2>/dev/null; then break; fi
  sleep 3
done
docker compose exec -T speech python test_contract.py
echo
echo "Añade a la configuración de Creative Studio (Coolify):"
echo "  STUDIO_SPEECH_URL=http://eveliax-speech:8000"
echo "  STUDIO_SPEECH_TOKEN=<valor de SPEECH_TOKEN en deployment/speech/.env>"
