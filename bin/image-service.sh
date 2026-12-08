#!/usr/bin/env bash
set -euo pipefail
cd "$(dirname "$0")/.."
command -v docker >/dev/null || { echo 'Docker Compose requerido'; exit 1; }
docker compose version >/dev/null
case "${1:-}" in
  up)
    if [[ ! -f .image-worker.env ]]; then
      (umask 077; set -o noclobber; printf 'WORKER_TOKEN=%s\n' "$(openssl rand -hex 32)" > .image-worker.env)
    fi
    chmod 600 .image-worker.env
    docker compose -f compose.image.yml up -d --build --wait
    echo "Worker disponible en http://127.0.0.1:${STUDIO_IMAGE_PORT:-7860}"
    echo 'Configura la URL y el token de .image-worker.env en Motores de imagen. No compartas el token.'
    ;;
  status) docker compose -f compose.image.yml ps ;;
  logs) docker compose -f compose.image.yml logs --tail=100 image-worker ;;
  stop) docker compose -f compose.image.yml stop ;;
  *) echo 'Uso: bash bin/image-service.sh {up|status|logs|stop}'; exit 2 ;;
esac
