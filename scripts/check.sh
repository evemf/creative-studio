#!/usr/bin/env bash
set -euo pipefail
python -m compileall -q studio
pytest -q
