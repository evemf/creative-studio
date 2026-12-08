#!/usr/bin/env bash
set -euo pipefail
cd "$(dirname "$0")/.."
export IMAGE_DOMAIN="${1:?Uso: bash bin/deploy-image-remote.sh dominio}"
[[ "$IMAGE_DOMAIN" =~ ^[a-zA-Z0-9.-]+\.[a-zA-Z]{2,}$ ]] || exit 2
command -v openssl >/dev/null
command -v docker >/dev/null
docker compose version >/dev/null
if [[ ! -f .image-worker.env ]]; then
  (umask 077; set -o noclobber; printf 'WORKER_TOKEN=%s\n' "$(openssl rand -hex 32)" > .image-worker.env)
fi
chmod 600 .image-worker.env
docker compose -f compose.image.remote.yml up -d --build --wait --wait-timeout 600
printf 'URL: https://%s\nToken: consulta .image-worker.env en privado\n' "$IMAGE_DOMAIN"
