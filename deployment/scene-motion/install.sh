#!/usr/bin/env bash
set -euo pipefail
cd "$(dirname "$0")"
umask 077
if [ ! -f .env ]; then
  printf 'SCENE_MOTION_TOKEN=%s\n' "$(openssl rand -hex 32)" > .env
fi
docker network inspect eveliax-ai >/dev/null 2>&1 || docker network create eveliax-ai
docker compose build
docker compose run --rm --no-deps scene-motion -m unittest discover -s /app -p test_scene.py
docker compose up -d
docker compose ps
echo "Private service started on eveliax-ai. Configure STUDIO_SCENE_MOTION_TOKEN in both Coolify apps using the value in .env."
