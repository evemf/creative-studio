#!/usr/bin/env bash
# Build on an authorized remote Linux builder, never on a developer's laptop.
# No GPU jobs, endpoint creation, volume purchases or automatic model downloads.
set -euo pipefail
cd "$(git rev-parse --show-toplevel)"
worker="${1:-}"
weights="${2:-}"
registry="${3:-}"
mode="${4:---check}"
[[ "$mode" == --check || "$mode" == --publish ]] || { echo "Use --check or --publish" >&2; exit 2; }
case "$worker" in
 echo) file=gpu-workers/avatar-speech/Dockerfile.echo; context=avatar_weights; name=gpu-avatar-speech ;;
 musetalk) file=gpu-workers/musetalk/Dockerfile; context=musetalk_weights; name=gpu-lip-sync ;;
 *) echo "Use: bash bin/avatar-worker-release.sh echo|musetalk /absolute/approved-weights registry/namespace [--publish]" >&2; exit 2 ;;
esac
[[ "$weights" == /* && -d "$weights" && -s "$weights/SHA256SUMS" ]] || { echo "Missing approved weights and SHA256SUMS" >&2; exit 2; }
[[ "$registry" =~ ^[a-z0-9][a-z0-9./:_-]+$ && "$registry" != */ ]] || { echo "Invalid registry namespace" >&2; exit 2; }
# The manifest is trusted operator input; every file must be covered, no symlinks.
python3 - "$weights" <<'PY'
import pathlib, re, sys
root=pathlib.Path(sys.argv[1])
files=set()
for line in (root/"SHA256SUMS").read_text().splitlines():
    match=re.fullmatch(r"[a-fA-F0-9]{64}  ([A-Za-z0-9_. /-]+)",line)
    if not match: raise SystemExit("Invalid checksum record")
    rel=pathlib.PurePosixPath(match[1])
    if rel.is_absolute() or ".." in rel.parts or str(rel) in files: raise SystemExit("Invalid checksum path")
    files.add(str(rel))
actual=set()
for path in root.rglob("*"):
    if path.is_symlink(): raise SystemExit("Symlinks not allowed")
    if path.is_file() and path.name!="SHA256SUMS": actual.add(path.relative_to(root).as_posix())
if actual!=files: raise SystemExit("Checksum manifest does not cover the exact weights directory")
PY
(cd "$weights" && sha256sum --strict -c SHA256SUMS >/dev/null)
[[ -z "$(git status --porcelain --untracked-files=no)" ]] || { echo "Commit tracked changes before building" >&2; exit 2; }
commit="$(git rev-parse HEAD)"
image="$registry/$name:sha-$commit"
echo "Worker: $worker"
echo "Image: $image"
echo "Weights manifest verified; no license or inference certification implied."
if [[ "$mode" == --check ]]; then
 echo "To build and push, rerun with --publish after confirming registry storage charges."
 exit 0
fi
docker buildx build --platform linux/amd64 --build-context "$context=$weights" \
 --file "$file" --tag "$image" --push .
docker buildx imagetools inspect "$image"
echo "Use the immutable digest above in the dedicated RunPod Serverless endpoint."
