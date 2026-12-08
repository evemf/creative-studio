#!/bin/sh
# Run on a dedicated, operator-owned Linux GPU host, not CDMON.
set -eu
[ "$#" = 2 ] || { echo 'Uso: install-owned.sh /ruta/ComfyUI COMMIT_GIT_REVISADO'; exit 2; }
root=$1; rev=$2
printf '%s' "$rev" | grep -Eq '^[0-9a-f]{40}$' || { echo 'Se requiere un commit completo revisado'; exit 2; }
command -v nvidia-smi >/dev/null; nvidia-smi
command -v git >/dev/null; command -v python3 >/dev/null
[ ! -e "$root" ] || { echo 'Ruta existente: no se sobrescribe'; exit 2; }
git clone https://github.com/comfyanonymous/ComfyUI.git "$root"
git -C "$root" checkout --detach "$rev"
python3 -m venv "$root/.venv"
"$root/.venv/bin/python" -m pip install -r "$root/requirements.txt"
"$root/.venv/bin/python" -c 'import torch; assert torch.cuda.is_available(), "CUDA no disponible"; print(torch.cuda.get_device_name(0))'
sh "$(dirname "$0")/download-sdxl.sh" "$root"
printf 'Motor instalado. Iniciar con: %s/.venv/bin/python %s/main.py --listen 127.0.0.1 --port 8188\n' "$root" "$root"
