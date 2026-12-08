#!/usr/bin/env bash
set -euo pipefail
cd "$(dirname "$0")/.."
command -v python3 >/dev/null || { echo 'Instala python3 y python3-venv'; exit 1; }
python3 -c 'import sys; assert (3,10) <= sys.version_info[:2] <= (3,13), "Se necesita Python 3.10–3.13"'
if [[ ! -x .venv/bin/python ]]; then python3 -m venv .venv; fi
.venv/bin/python -m pip install --only-binary=:all: -r gpu-workers/image/requirements.txt
.venv/bin/python -m pip check
export MODEL_DIR="${STUDIO_IMAGE_MODELS:-$HOME/.local/share/eveliax-studio/models}"
mkdir -p "$MODEL_DIR"
.venv/bin/python gpu-workers/image/models.py
.venv/bin/python -c 'import onnxruntime, fastapi, uvicorn, PIL; print("Dependencias OK")'
echo "Modelos: $MODEL_DIR"
