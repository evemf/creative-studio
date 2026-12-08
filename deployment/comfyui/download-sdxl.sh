#!/bin/sh
set -eu
[ "$#" = 1 ] || { echo 'Uso: sh download-sdxl.sh /ruta/ComfyUI'; exit 2; }
[ -f "$1/main.py" ] || { echo 'Instala ComfyUI primero'; exit 2; }
mkdir -p "$1/models/checkpoints"
f="$1/models/checkpoints/sd_xl_base_1.0.safetensors"
hash=31e35c80fc4829d14f90153f4c74cd59c90b779f6afe05a74cd6120b893f7e5b
if [ ! -f "$f" ]; then
 curl --fail --location --proto '=https' --proto-redir '=https' --continue-at - --output "$f.part" 'https://huggingface.co/stabilityai/stable-diffusion-xl-base-1.0/resolve/main/sd_xl_base_1.0.safetensors'
 printf '%s  %s\n' "$hash" "$f.part" | sha256sum -c -
 mv "$f.part" "$f"
fi
printf '%s  %s\n' "$hash" "$f" | sha256sum -c -
