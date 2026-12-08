#!/usr/bin/env bash
set -euo pipefail
cd "$(dirname "$0")/.."
export STUDIO_DEVELOPMENT_LIGHT=1
if [[ "${1:-}" != "--images" ]]; then
  echo 'Uso: bash bin/dev-worker.sh --images'
  echo 'Procesa una operación pendiente de imagen; puede consumir cuota autorizada.'
  exit 2
fi
exec php -d memory_limit=256M bin/worker.php --images-only --max-tasks=1
