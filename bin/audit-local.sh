#!/usr/bin/env bash
set -euo pipefail
cd "$(dirname "$0")/.."
export STUDIO_IMAGE_MODELS="${STUDIO_IMAGE_MODELS:-$HOME/.local/share/eveliax-studio/models}"
if [[ -x .venv/bin/python3 ]]; then export PATH="$PWD/.venv/bin:$PATH"; fi
# Never inherit the application configuration override in destructive tests.
unset STUDIO_CONFIG
if [[ -z ${STUDIO_TEST_DSN:-} ]]; then
  docker compose -f docker-compose.test.yml up -d --wait
fi
bash bin/test.sh "$@"
