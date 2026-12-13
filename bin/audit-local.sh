#!/usr/bin/env bash
set -euo pipefail
cd "$(dirname "$0")/.."
export STUDIO_IMAGE_MODELS="${STUDIO_IMAGE_MODELS:-$HOME/.local/share/eveliax-studio/models}"
if [[ -x .venv/bin/python3 ]]; then export PATH="$PWD/.venv/bin:$PATH"; fi
# Never inherit the application configuration override in destructive tests.
unset STUDIO_CONFIG
# test.sh owns the lifecycle of the disposable test database.
exec bash bin/test.sh "$@"
