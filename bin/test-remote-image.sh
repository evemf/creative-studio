#!/usr/bin/env bash
set -euo pipefail
cd "$(dirname "$0")/.."
read -rp 'URL HTTPS del worker: ' STUDIO_TEST_IMAGE_URL
read -rsp 'Token privado: ' STUDIO_TEST_IMAGE_TOKEN; echo
read -rp '¿Servidor de cuota fija sin cargos por petición ni escalado automático, autorizado? (yes/no): ' STUDIO_TEST_IMAGE_FIXED_CONFIRMED
[[ "$STUDIO_TEST_IMAGE_FIXED_CONFIRMED" == yes ]] || exit 2
export STUDIO_TEST_IMAGE_URL STUDIO_TEST_IMAGE_TOKEN STUDIO_TEST_IMAGE_FIXED_CONFIRMED
curl --fail --silent --show-error --max-time 20 "${STUDIO_TEST_IMAGE_URL%/}/health"; echo
bash bin/audit-local.sh
