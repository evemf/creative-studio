#!/usr/bin/env bash
# Local development only. No deployment, no migrations, no paid jobs.
set -euo pipefail
umask 077
cd "$(dirname "$0")/.."
root="$(pwd -P)"
state="$root/.git/studio-dev"
mkdir -p "$state"
web=8094
ollama=11434
remote_web=18095
port_open(){ ss -H -ltn "sport = :$1" | grep -q .; }
check_http(){
  local label="$1" url="$2"
  local code
  code=$(curl -sS -o /dev/null -w '%{http_code}' --max-time 4 "$url" 2>/dev/null) || code=000
  printf '%-25s %-35s HTTP %s\n' "$label" "$url" "$code"
}
owned_web(){
  [[ -f "$state/web.pid" ]] || return 1
  local p
  read -r p < "$state/web.pid"
  [[ "$p" =~ ^[0-9]+$ && -r "/proc/$p/cmdline" ]] || return 1
  [[ "$(readlink -f "/proc/$p/cwd" 2>/dev/null)" == "$root" ]] || return 1
  [[ "$(tr '\0' ' ' < "/proc/$p/cmdline")" == "php -d memory_limit=256M -S 127.0.0.1:$web -t public " ]]
}
show_status(){
  echo "=== Rama ==="; git status --short --branch
  echo "=== Web y túneles ==="
  check_http 'Desarrollo' "http://127.0.0.1:$web/"
  check_http 'Contabo / preproducción' "http://127.0.0.1:$remote_web/"
  check_http 'Ollama' "http://127.0.0.1:$ollama/api/version"
  echo "=== Puertos ==="
  ss -ltnp | grep -E ':(8094|18095|3309|3307|11434)\b' || true
  echo "=== Contenedores locales ==="
  docker ps --format '{{.Names}} | {{.Status}} | {{.Ports}}' 2>/dev/null || echo 'Docker no disponible'
  echo "=== Procesos gestionados por este script ==="
  if owned_web; then echo "PHP: $(cat "$state/web.pid")"; else echo 'PHP: externo o detenido'; fi
  if [[ -S "$state/ssh.sock" ]] && [[ -f "$state/ssh.host" ]]; then
    ssh -S "$state/ssh.sock" -O check "$(cat "$state/ssh.host")" 2>&1 || true
  else echo 'SSH: externo o detenido'; fi
}
case "${1:-status}" in
  start)
    if port_open "$web"; then
      echo "Puerto $web ya ocupado; no se inicia un segundo servidor."
    else
      [[ -f "${STUDIO_CONFIG:-config.php}" ]] || { echo 'Falta configuración local'; exit 1; }
      php -l "${STUDIO_CONFIG:-config.php}"
      php bin/preflight.php
      STUDIO_DEVELOPMENT_LIGHT=1 nohup php -d memory_limit=256M -S "127.0.0.1:$web" -t public >>"$state/web.log" 2>&1 </dev/null &
      printf '%s\n' "$!" > "$state/web.pid"
      sleep 1
    fi
    check_http 'Desarrollo' "http://127.0.0.1:$web/"
    ;;
  tunnel)
    host="${2:?Uso: bash bin/dev.sh tunnel usuario@servidor IP_DOCKER_OLLAMA [clave]}"
    ip="${3:?Indica la IP privada de Ollama obtenida con docker inspect}"
    key="${4:-}"
    [[ "$host" =~ ^[a-zA-Z0-9_.-]+@[a-zA-Z0-9_.-]+$ && "$ip" =~ ^(10\.[0-9]{1,3}\.[0-9]{1,3}\.[0-9]{1,3}|172\.(1[6-9]|2[0-9]|3[01])\.[0-9]{1,3}\.[0-9]{1,3}|192\.168\.[0-9]{1,3}\.[0-9]{1,3})$ ]] || { echo 'Host o IP privada inválidos'; exit 2; }
    if [[ -S "$state/ssh.sock" ]]; then echo 'Ya existe un túnel gestionado; no se reemplaza.'; show_status; exit 0; fi
    args=()
    if [[ -n "$key" ]]; then [[ -f "$key" ]] || { echo 'Clave no encontrada'; exit 2; }; args+=(-i "$key"); fi
    if ! port_open "$remote_web"; then args+=(-L "127.0.0.1:$remote_web:127.0.0.1:8095"); else echo "Puerto $remote_web ocupado; se conserva."; fi
    if ! port_open "$ollama"; then args+=(-L "127.0.0.1:$ollama:$ip:11434"); else echo "Puerto $ollama ocupado; se conserva."; fi
    if port_open "$remote_web" && port_open "$ollama"; then show_status; exit 0; fi
    ssh -fNM -S "$state/ssh.sock" -o ControlPersist=no -o ExitOnForwardFailure=yes -o ServerAliveInterval=30 -o ServerAliveCountMax=3 "${args[@]}" "$host"
    printf '%s\n' "$host" > "$state/ssh.host"
    show_status
    ;;
  stop)
    if owned_web; then
      kill "$(cat "$state/web.pid")"
      rm -f "$state/web.pid"
      echo 'PHP gestionado detenido.'
    else echo 'No se detiene ningún servidor PHP externo.'; fi
    if [[ -S "$state/ssh.sock" && -f "$state/ssh.host" ]]; then
      ssh -S "$state/ssh.sock" -O exit "$(cat "$state/ssh.host")"
      rm -f "$state/ssh.host"
    else echo 'No se detiene ningún túnel externo.'; fi
    ;;
  update)
    [[ "$(git branch --show-current)" == develop ]] || { echo 'Solo permitido en develop'; exit 2; }
    [[ -z "$(git status --porcelain)" ]] || { echo 'Hay cambios locales: no se modifica el repositorio'; exit 2; }
    git pull --ff-only origin develop
    echo 'Código actualizado. Las migraciones se ejecutan explícitamente tras verificar la configuración local.'
    ;;
  logs) touch "$state/web.log"; tail -n 80 -f "$state/web.log";;
  status) show_status;;
  *) echo 'Uso: bash bin/dev.sh start|status|tunnel|stop|update|logs'; exit 2;;
esac
