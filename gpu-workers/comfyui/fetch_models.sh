#!/usr/bin/env bash
# Download and verify the pinned weights into a model directory (image build or network volume).
#   bash fetch_models.sh /comfyui/models        (inside the Docker build)
#   bash fetch_models.sh /runpod-volume/models  (once, from a temporary pod attached to the volume)
#   bash fetch_models.sh /runpod-volume/models models-a14b.txt   (cinematic profile weights)
set -euo pipefail
dest="${1:?models directory}"
list="${2:-models.txt}"
case "$list" in models.txt|models-a14b.txt) ;; *) echo "unknown model list" >&2; exit 2;; esac
cd "$(dirname "$0")"
grep -v '^#' "$list" | while read -r sub name sum url; do
  [[ -z "$sub" ]] && continue
  mkdir -p "$dest/$sub"
  f="$dest/$sub/$name"
  if [[ -f "$f" ]] && echo "$sum  $f" | sha256sum -c --status; then echo "ok $name"; continue; fi
  curl -fL --retry 3 -o "$f.part" "$url"
  echo "$sum  $f.part" | sha256sum -c --status || { rm -f "$f.part"; echo "checksum mismatch $name" >&2; exit 1; }
  mv "$f.part" "$f"; echo "downloaded $name"
done
