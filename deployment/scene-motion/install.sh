#!/usr/bin/env bash
set -euo pipefail
cd "$(dirname "$0")"
mkdir -p work
chmod 700 work
# Match host ownership for generated masks.
export COMPOSE_PROJECT_NAME=studio-scene-motion
docker compose build
docker compose run --rm --user "$(id -u):$(id -g)" scene-motion --help
docker compose run --rm --user "$(id -u):$(id -g)" --entrypoint python scene-motion -c 'from sam2.build_sam import build_sam2; build_sam2("configs/sam2.1/sam2.1_hiera_t.yaml","/models/sam2.1_hiera_tiny.pt",device="cpu",apply_postprocessing=False); print("SAM2 checkpoint loaded")'
