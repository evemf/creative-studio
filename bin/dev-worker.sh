#!/usr/bin/env bash
set -euo pipefail
cd "$(dirname "$0")/.."
export STUDIO_DEVELOPMENT_LIGHT=1
case "${1:-}" in
 --images) exec php -d memory_limit=256M bin/worker.php --images-only --max-tasks=1 ;;
 --campaign-media) exec php -d memory_limit=256M bin/worker.php --campaign-media ;;
 *) echo 'Uso: bash bin/dev-worker.sh --images | --campaign-media'; exit 2 ;;
esac
