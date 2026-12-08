#!/bin/sh
set -eu
for cmd in ffmpeg ffprobe; do
  command -v "$cmd" >/dev/null || { echo "Falta $cmd"; exit 1; }
done
if ! command -v espeak >/dev/null && ! command -v espeak-ng >/dev/null; then
  echo 'Falta eSpeak. En Ubuntu: sudo apt install espeak-ng ffmpeg'; exit 1
fi
php tests/local_narration.php
