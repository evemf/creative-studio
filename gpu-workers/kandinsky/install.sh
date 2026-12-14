#!/usr/bin/env bash
# Execute ONLY on an existing authorized GPU host. No infrastructure creation.
set -euo pipefail
root="${KANDINSKY_REPO:-/opt/kandinsky-6}"
rev=73b892b730885e02ab58fbf7fc5cb10b78e1e3da
: "${KANDINSKY_HOME:?Set a persistent authorized model volume}"
[[ "${1:-}" == "--apply" ]] || { echo "Use --apply after confirming available disk, CUDA 13 and existing GPU budget."; exit 2; }
nvidia-smi -L
command -v uv >/dev/null
command -v just >/dev/null
command -v ffmpeg >/dev/null
command -v ffprobe >/dev/null
if [[ ! -e "$root" ]]; then git clone https://github.com/kandinskylab/kandinsky-6.git "$root"; fi
[[ "$(git -C "$root" remote get-url origin)" == "https://github.com/kandinskylab/kandinsky-6.git" ]]
git -C "$root" fetch origin "$rev"
git -C "$root" checkout --detach "$rev"
cd "$root"
just setup
just download lite-distill
uv pip install --python .venv/bin/python runpod==1.7.13
echo "Runtime and weights prepared; verify actual generation before enabling the endpoint."
