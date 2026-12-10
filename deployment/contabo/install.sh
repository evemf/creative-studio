#!/usr/bin/env bash
# Creative Studio · self-hosted CPU services on the Contabo VPS (8 vCPU, ~24 GB RAM, no GPU).
# Idempotent and safe to re-run: never deletes data, never contracts paid resources,
# never enables paid GPU. Secrets are generated once into .env files (mode 600) and never printed.
#
#   sudo bash deployment/contabo/install.sh --check          read-only verification
#   sudo bash deployment/contabo/install.sh                  install / update everything
#   sudo bash deployment/contabo/install.sh speech image     only the named components
#
# Components: network · speech (Piper + Whisper) · image (IS-Net + Real-ESRGAN) · ollama (models) · searxng (verify)
set -euo pipefail
ROOT="$(cd "$(dirname "$0")/../.." && pwd)"
MODE=install
COMPONENTS=()
for a in "$@"; do case "$a" in --check) MODE=check ;; -h|--help) sed -n 2,12p "$0"; exit 0 ;; *) COMPONENTS+=("$a") ;; esac; done
[[ ${#COMPONENTS[@]} -eq 0 ]] && COMPONENTS=(network speech image ollama searxng)
# Apache-2.0 models that run acceptably on 8 vCPU (q4). Override with OLLAMA_MODELS="a b".
OLLAMA_MODELS="${OLLAMA_MODELS:-qwen2.5:7b-instruct qwen2.5:3b-instruct}"
OLLAMA_CONTAINER="${OLLAMA_CONTAINER:-eveliax-ollama}"
SEARXNG_CONTAINER="${SEARXNG_CONTAINER:-eveliax-searxng}"
ok() { printf '  \033[32m✓\033[0m %s\n' "$*"; }
warn() { printf '  \033[33m!\033[0m %s\n' "$*"; }
fail() { printf '  \033[31m✗\033[0m %s\n' "$*"; FAILED=1; }
FAILED=0
want() { local c; for c in "${COMPONENTS[@]}"; do [[ "$c" == "$1" ]] && return 0; done; return 1; }
in_net() { docker run --rm --network eveliax-ai curlimages/curl:8.11.1 -fsS --max-time 10 "$@"; }

echo "== Comprobaciones previas"
command -v docker >/dev/null || { fail "Docker no instalado"; exit 1; }
docker compose version >/dev/null || { fail "Docker Compose v2 no disponible"; exit 1; }
mem_gb=$(awk '/MemTotal/ {printf "%d", $2/1024/1024}' /proc/meminfo)
cpus=$(nproc)
disk_gb=$(df -BG --output=avail / | tail -1 | tr -dc 0-9)
ok "CPU: $cpus · RAM: ${mem_gb} GB · disco libre: ${disk_gb} GB"
[[ $mem_gb -ge 20 ]] || warn "Menos de 20 GB de RAM: usa OLLAMA_MODELS=qwen2.5:3b-instruct y WHISPER_MODEL=base"
[[ $disk_gb -ge 25 ]] || warn "Menos de 25 GB libres: los modelos ocupan ~12 GB"
# Memory budget (limits in the compose files): studio web 2 + worker 3 + db 2 + speech 3 + image 2 + ollama 7B q4 ≈ 6 → 18 GB
if [[ $mem_gb -ge 18 ]]; then ok "Presupuesto de memoria previsto: ~18 GB de ${mem_gb} GB (Ollama 7B q4 ≈ 6 GB)"; else warn "Presupuesto previsto ~18 GB supera la RAM (${mem_gb} GB): reduce modelos o límites"; fi

if want network; then
  echo "== Red interna eveliax-ai"
  if docker network inspect eveliax-ai >/dev/null 2>&1; then ok "red existente"
  elif [[ $MODE == check ]]; then fail "falta la red eveliax-ai"
  else docker network create eveliax-ai >/dev/null && ok "red creada"; fi
fi

if want speech; then
  echo "== Voz y transcripción (Piper ca/es/en + faster-whisper)"
  if [[ $MODE == install ]]; then bash "$ROOT/deployment/speech/install.sh" >/tmp/studio-speech-install.log 2>&1 && ok "servicio instalado y prueba de contrato superada" || { fail "instalación de voz fallida (ver /tmp/studio-speech-install.log)"; }; fi
  if docker ps --format '{{.Names}}' | grep -qx eveliax-speech && docker exec eveliax-speech python -c "import urllib.request;urllib.request.urlopen('http://127.0.0.1:8000/health',timeout=8)" >/dev/null 2>&1; then ok "eveliax-speech sano"
  else fail "eveliax-speech no responde"; fi
fi

if want image; then
  echo "== Worker de imagen CPU (IS-Net, Real-ESRGAN)"
  cd "$ROOT/deployment/image-cpu"
  if [[ $MODE == install ]]; then
    ( umask 077; [[ -f .env ]] || printf 'WORKER_TOKEN=%s\n' "$(openssl rand -hex 32)" > .env )
    docker compose build >/tmp/studio-image-build.log 2>&1 && docker compose up -d >/dev/null && ok "worker construido y arrancado" || fail "construcción fallida (ver /tmp/studio-image-build.log)"
  fi
  for i in $(seq 1 30); do docker exec eveliax-image python -c "import urllib.request;urllib.request.urlopen('http://127.0.0.1:7860/health',timeout=4)" >/dev/null 2>&1 && break; sleep 3; done
  docker exec eveliax-image python -c "import urllib.request;urllib.request.urlopen('http://127.0.0.1:7860/health',timeout=4)" >/dev/null 2>&1 && ok "eveliax-image sano" || fail "eveliax-image no responde"
  cd "$ROOT"
fi

if want ollama; then
  echo "== Ollama (modelos de lenguaje propios)"
  if docker ps --format '{{.Names}}' | grep -qx "$OLLAMA_CONTAINER"; then
    OLL=(docker exec "$OLLAMA_CONTAINER" ollama)
    docker network inspect eveliax-ai --format '{{range .Containers}}{{.Name}} {{end}}' | grep -qw "$OLLAMA_CONTAINER" \
      || { [[ $MODE == install ]] && docker network connect eveliax-ai "$OLLAMA_CONTAINER" && ok "Ollama conectado a eveliax-ai" || fail "Ollama fuera de la red eveliax-ai"; }
  elif command -v ollama >/dev/null; then OLL=(ollama); warn "Ollama instalado en el host: Creative Studio necesita alcanzarlo como http://eveliax-ollama:11434 (contenedor en eveliax-ai)"
  else fail "Ollama no encontrado (contenedor $OLLAMA_CONTAINER ni binario)"; OLL=(); fi
  if [[ ${#OLL[@]} -gt 0 ]]; then
    have=$("${OLL[@]}" list 2>/dev/null | awk 'NR>1 {print $1}')
    for m in $OLLAMA_MODELS; do
      if grep -qx "$m" <<<"$have"; then ok "modelo $m presente"
      elif [[ $MODE == install ]]; then "${OLL[@]}" pull "$m" >/dev/null && ok "modelo $m descargado" || fail "no se pudo descargar $m"
      else fail "falta el modelo $m"; fi
    done
    first=${OLLAMA_MODELS%% *}
    if out=$("${OLL[@]}" run "$first" 'Responde solo con la palabra: listo' 2>/dev/null) && grep -qi listo <<<"$out"; then ok "inferencia real con $first"; else warn "no se pudo verificar una inferencia con $first"; fi
  fi
fi

if want searxng; then
  echo "== SearXNG (investigación sin API de pago)"
  if docker ps --format '{{.Names}}' | grep -qx "$SEARXNG_CONTAINER"; then
    if in_net "http://$SEARXNG_CONTAINER:8080/search?q=Barcelona&format=json" 2>/dev/null | grep -q '"results"'; then ok "búsqueda JSON real desde la red interna"
    else fail "SearXNG no devuelve JSON en la red interna (activa format json en settings.yml y conéctalo a eveliax-ai)"; fi
  else warn "contenedor $SEARXNG_CONTAINER no encontrado: instala con deployment/searxng/install.sh o ajusta SEARXNG_CONTAINER"; fi
fi

echo
echo "== Variables para Creative Studio en Coolify (valores en los .env indicados, no se muestran)"
echo "  STUDIO_SPEECH_URL=http://eveliax-speech:8000      STUDIO_SPEECH_TOKEN=<deployment/speech/.env SPEECH_TOKEN>"
echo "  STUDIO_OLLAMA_CONFIRMED=1                          (Ollama en hardware propio de cuota fija)"
echo "  STUDIO_GENERATION_FREE_ONLY=1                      (no lo cambies a 0 sin autorizar gasto de GPU)"
echo "  Worker de imagen: Superadministración → Motores de imagen → worker propio, URL http://eveliax-image:7860,"
echo "  token = <deployment/image-cpu/.env WORKER_TOKEN>, declaración «servidor de cuota fija»."
[[ $FAILED -eq 0 ]] && echo "Todo correcto." || { echo "Hay comprobaciones fallidas." >&2; exit 1; }
