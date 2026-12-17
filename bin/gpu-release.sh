#!/usr/bin/env bash
# Publish only workers whose runtime inputs changed; no build or GPU API calls here.
# Run from a clone: bash bin/gpu-release.sh voice [--publish]
set -euo pipefail
cd "$(git rev-parse --show-toplevel)"
worker="${1:-}"
mode="${2:---check}"
from="${3:-production}"   # release only what has been validated in production (override: develop or a commit)
[[ "$mode" == --check || "$mode" == --publish ]] || { echo "Use --check or --publish" >&2; exit 2; }
case "$worker" in
  voice) dockerfile=gpu-workers/voice/Dockerfile ;;
  video) dockerfile=gpu-workers/comfyui/Dockerfile ;;
  music|sfx) dockerfile="gpu-workers/audio/Dockerfile.$worker" ;;
  avatar) dockerfile=gpu-workers/avatar-speech/Dockerfile ;;
  lipsync) dockerfile=gpu-workers/musetalk/Dockerfile ;;
  voice-finetune) dockerfile=gpu-workers/zipvoice-finetune/Dockerfile ;;
  *) echo "Use: bash bin/gpu-release.sh voice|video|music|sfx|avatar|lipsync|voice-finetune [--check|--publish] [production|develop|<commit>]" >&2; exit 2 ;;
esac
[[ "$from" =~ ^[A-Za-z0-9._/-]{1,80}$ ]] || { echo "Invalid source ref" >&2; exit 2; }
branch="gpu-$worker"
git fetch origin develop production
if ! git ls-remote --exit-code --heads origin "refs/heads/$branch" >/dev/null; then
  echo "$branch: no deployment branch exists (nothing to compare)."
  [[ "$mode" == --publish ]] || exit 0
  src_ref="$(git rev-parse -q --verify "refs/remotes/origin/$from^{commit}" || git rev-parse --verify "$from^{commit}")"
  git push origin "$src_ref:refs/heads/$branch"
  echo "Branch created from $from; no RunPod endpoint or inference has been provisioned."
  exit 0
fi
git fetch origin "$branch"
if git rev-parse -q --verify "refs/remotes/origin/$from^{commit}" >/dev/null; then source="$(git rev-parse "refs/remotes/origin/$from")"
else source="$(git rev-parse --verify "$from^{commit}")"; fi
# Runtime inputs = the Dockerfile plus every repository file it COPY/ADDs, read from the source commit
# (so a new COPY line can never be missed), plus .dockerignore which shapes the build context.
mapfile -t paths < <(git show "$source:$dockerfile" | python3 -c '
import shlex, sys
out = []
for line in sys.stdin:
    t = line.strip()
    if not t.upper().startswith(("COPY ", "ADD ")): continue
    args = [a for a in shlex.split(t)[1:] if not a.startswith("--")]
    out += [a for a in args[:-1] if a.startswith("gpu-workers/") or a.startswith("bin/")]
print("\n".join(dict.fromkeys(out)))')
paths=("$dockerfile" "${paths[@]}" .dockerignore)
echo "$branch inputs: ${paths[*]}"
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
echo "Published $branch from $from ($source). Check RunPod Builds / release status; do not submit paid jobs until ready."
