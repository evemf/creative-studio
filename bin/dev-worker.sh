#!/usr/bin/env bash
set -euo pipefail
cd "$(dirname "$0")/.."
export STUDIO_DEVELOPMENT_LIGHT=1
case "${1:-}" in
 --images) exec php -d memory_limit=256M bin/worker.php --images-only --max-tasks=1 ;;
 --campaign-media)
   if [[ "${2:-}" == '--watch' ]]; then
     echo 'Producción de campañas (Ctrl+C para detener). No publica ni activa GPU de pago.'
     while true; do php -d memory_limit=256M bin/worker.php --campaign-media; sleep 20; done
   else exec php -d memory_limit=256M bin/worker.php --campaign-media; fi ;;
 *) echo 'Uso: bash bin/dev-worker.sh --images | --campaign-media'; exit 2 ;;
esac
