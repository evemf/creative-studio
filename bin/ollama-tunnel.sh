#!/usr/bin/env bash
# Secure, temporary access from WSL to the private Ollama on Contabo for real tests.
#   bash bin/ollama-tunnel.sh usuario@contabo [puerto_local]
# - Opens an SSH local forward bound to 127.0.0.1 only: nothing is published on the server or here.
# - Targets the container's address on its Docker network, so Ollama keeps no host port.
# - Read-only on the server: it inspects, it never changes firewall, Docker or Ollama.
# Stop with Ctrl+C. Then run, in another terminal:
#   STUDIO_TEST_OLLAMA_URL=http://127.0.0.1:<puerto> php bin/ollama-check.php
#   STUDIO_TEST_DSN=...studio_test... STUDIO_TEST_OLLAMA_URL=http://127.0.0.1:<puerto> php tests/integration/knowledge_real.php
set -euo pipefail
host="${1:?Uso: bash bin/ollama-tunnel.sh usuario@contabo [puerto_local]}"
port="${2:-11434}"
container="${OLLAMA_CONTAINER:-eveliax-ollama}"
[[ "$port" =~ ^[0-9]{2,5}$ ]] || { echo "Puerto no válido" >&2; exit 2; }
[[ "$container" =~ ^[a-zA-Z0-9_.-]+$ ]] || { echo "Contenedor no válido" >&2; exit 2; }
if ss -ltnH "( sport = :$port )" 2>/dev/null | grep -q .; then echo "El puerto local $port ya está en uso" >&2; exit 1; fi
echo "== Comprobaciones en $host (solo lectura)"
ip=$(ssh -o BatchMode=yes "$host" "docker inspect -f '{{range .NetworkSettings.Networks}}{{.IPAddress}} {{end}}' '$container'" | awk '{print $1}')
[[ "$ip" =~ ^[0-9]+(\.[0-9]+){3}$ ]] || { echo "No se encontró la IP interna de $container" >&2; exit 1; }
published=$(ssh -o BatchMode=yes "$host" "docker port '$container' 2>/dev/null; ss -ltnH '( sport = :11434 )' 2>/dev/null" || true)
if grep -Eq '0\.0\.0\.0|\[::\]|\*:11434' <<<"$published"; then
  echo "AVISO DE SEGURIDAD: Ollama parece escuchar en todas las interfaces del servidor:" >&2
  echo "$published" >&2
  echo "Quita la publicación de puertos del contenedor (ports:) o limítala a 127.0.0.1 y revisa el cortafuegos. No se abre el túnel." >&2
  exit 3
fi
echo "Ollama sin puertos públicos. IP interna: $ip"
echo "== Túnel 127.0.0.1:$port → $ip:11434 (Ctrl+C para cerrar)"
exec ssh -N -o ExitOnForwardFailure=yes -o ServerAliveInterval=30 -L "127.0.0.1:$port:$ip:11434" "$host"
