#!/usr/bin/env bash
set -euo pipefail
cd "$(dirname "$0")/.."
[[ -f .env ]] || { echo 'Missing .env'; exit 1; }
[[ $(git branch --show-current) == develop ]] || { echo 'Switch to develop'; exit 1; }
[[ -z $(git status --porcelain) ]] || { echo 'Commit or stash local changes first'; exit 1; }
bash scripts/backup.sh
git pull --ff-only origin develop
docker compose config --quiet
docker compose up -d --build --wait
docker compose exec -T web python -m studio.integrity
