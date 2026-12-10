#!/usr/bin/env bash
# Publish only workers whose runtime inputs changed; no build or GPU API calls here.
# Run from a clone: bash bin/gpu-release.sh voice [--publish]
set -euo pipefail
cd "$(git rev-parse --show-toplevel)"
worker="${1:-}"
mode="${2:---check}"
[[ "$mode" == --check || "$mode" == --publish ]] || { echo "Use --check or --publish" >&2; exit 2; }
case "$worker" in
  voice) paths=(gpu-workers/voice/Dockerfile gpu-workers/voice/requirements.txt gpu-workers/voice/handler.py gpu-workers/voice/warmup.py) ;;
  video) paths=(gpu-workers/comfyui/Dockerfile gpu-workers/comfyui/handler.py gpu-workers/comfyui/extra_model_paths.yaml gpu-workers/comfyui/models.txt gpu-workers/comfyui/fetch_models.sh) ;;
  music|sfx) paths=("gpu-workers/audio/Dockerfile.$worker" gpu-workers/audio/handler.py gpu-workers/audio/warmup.py) ;;
  *) echo "Use: bash bin/gpu-release.sh voice|video|music|sfx [--publish]" >&2; exit 2 ;;
esac
paths+=(.dockerignore)
branch="gpu-$worker"
git fetch origin develop "$branch"
source="$(git rev-parse refs/remotes/origin/develop)"
target="$(git rev-parse "refs/remotes/origin/$branch")"
if git diff --quiet "$target" "$source" -- "${paths[@]}"; then
  echo "$branch: runtime unchanged; no release or rebuild needed."
  exit 0
fi
echo "$branch: runtime changes:"
git diff --stat "$target" "$source" -- "${paths[@]}"
if [[ "$mode" != --publish ]]; then
  echo "Review the changes, then run with --publish to update the RunPod branch."
  exit 0
fi
git merge-base --is-ancestor "$target" "$source" || { echo "Non-fast-forward: review branch history manually; no forced push." >&2; exit 1; }
git push origin "$source:refs/heads/$branch"
echo "Published $branch. Check RunPod Builds / release status; do not submit paid jobs until ready."
