#!/usr/bin/env bash
set -euo pipefail
cd "$(dirname "$0")"
umask 077
if [ ! -f .env ]; then
  printf 'SCENE_MOTION_TOKEN=%s\n' "$(openssl rand -hex 32)" > .env
fi
docker compose build
docker compose run --rm --no-deps scene-motion -m unittest discover -s /app -p test_scene.py
docker compose up -d
docker compose ps
echo "Private service started; attach application network and configure matching token before use."
