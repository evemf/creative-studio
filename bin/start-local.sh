#!/usr/bin/env bash
set -euo pipefail
cd "$(dirname "$0")/.."
command -v php >/dev/null || { echo 'PHP no instalado'; exit 1; }
php -l "${STUDIO_CONFIG:-config.php}"
php bin/preflight.php
if curl --silent --max-time 2 --output /dev/null http://127.0.0.1:8094/; then
  echo 'Ya responde un servidor en 8094; comprueba que sea Creative Studio.'
  exit 0
fi
export STUDIO_DEVELOPMENT_LIGHT=1
exec php -d memory_limit=256M -d upload_max_filesize=50M -d post_max_size=64M -d max_execution_time=180 -S 127.0.0.1:8094 -t public
