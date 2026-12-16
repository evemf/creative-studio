#!/usr/bin/env bash
# Explicitly provision two small open-weight models on the existing Contabo Docker service.
# No external inference, no GPU, no automatic model selection.
set -euo pipefail
[[ "${1:-}" == --apply ]] || { echo "Use --apply on the authorized Contabo host (downloads approximately 4 GB)."; exit 2; }
docker exec eveliax-ollama ollama list
for model in qwen3.5:2b qwen3.5:0.8b; do
  docker exec eveliax-ollama ollama pull "$model"
done
echo "Download complete. Run bin/model-acceptance.php --group=text-fallback --actor=ADMIN_ID in the updated web container before routing client requests."
