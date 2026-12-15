#!/bin/sh
# Read-only deployment diagnosis on the Contabo host (run as a user allowed to use docker).
# Prints container state, health, deployed commit/branch, host ports, recent errors and
# Traefik routing for the Creative Studio apps. Never prints environment secrets.
#   sh deployment/contabo/diagnose.sh [studio.eveliax.com studio-dev.eveliax.com]
set -u
HOSTS="${*:-studio.eveliax.com studio-dev.eveliax.com}"
echo "== Fecha: $(date -u +%FT%TZ) · host $(hostname)"
echo "== Contenedores (nombre · imagen · creado · estado)"
docker ps -a --format '{{.Names}}\t{{.Image}}\t{{.CreatedAt}}\t{{.Status}}' | grep -iE 'studio|web-|worker-|db-|coolify-proxy|traefik' || echo "(ninguno)"
echo
echo "== Identidad desplegada y salud por contenedor de la aplicación"
for c in $(docker ps -a --format '{{.Names}}' | grep -iE '^(web|worker)-|studio'); do
  commit=$(docker inspect -f '{{range .Config.Env}}{{println .}}{{end}}' "$c" 2>/dev/null | grep -E '^(SOURCE_COMMIT|COOLIFY_BRANCH|COOLIFY_FQDN|COOLIFY_URL|STUDIO_PUBLIC_URL|STUDIO_WORKER_ENABLED)=' | tr '\n' ' ')
  health=$(docker inspect -f '{{if .State.Health}}{{.State.Health.Status}}{{else}}sin healthcheck{{end}} · reinicios {{.RestartCount}} · {{.State.Status}}' "$c" 2>/dev/null)
  echo "- $c: $health"
  echo "    $commit"
  docker inspect -f '{{if .State.Health}}{{range .State.Health.Log}}    healthcheck exit={{.ExitCode}} {{.Output}}{{end}}{{end}}' "$c" 2>/dev/null | tail -2 | cut -c1-240
done
echo
echo "== Puertos publicados en el host (conflictos entre entornos)"
docker ps --format '{{.Names}}\t{{.Ports}}' | grep -E '127\.0\.0\.1:|0\.0\.0\.0:' | grep -iE 'studio|web-' || echo "(sin puertos de host)"
ss -ltnp 2>/dev/null | grep -E ':(8095|8096|8097)\b' || true
echo
echo "== Errores recientes de despliegue/arranque (sin variables de entorno)"
for c in $(docker ps -a --format '{{.Names}}' | grep -iE '^(web|worker)-|studio'); do
  echo "-- $c"; docker logs --tail 200 "$c" 2>&1 | grep -iE 'error|fatal|fail|denied|migrat|address already|port is already' | grep -viE 'password|secret|token|key=' | tail -8 | cut -c1-240
done
echo
echo "== Traefik: routers y errores para los dominios"
proxy=$(docker ps --format '{{.Names}}' | grep -E 'coolify-proxy|traefik' | head -1)
if [ -n "$proxy" ]; then
  for h in $HOSTS; do
    echo "-- $h"
    docker ps --format '{{.Names}}' | while read n; do docker inspect -f '{{range $k,$v := .Config.Labels}}{{if or (eq $k "traefik.enable") (and (ge (len $k) 15) (eq (slice $k 0 15) "traefik.http.ro"))}}{{$k}}={{$v}}{{"\n"}}{{end}}{{end}}' "$n" 2>/dev/null | grep -F "$h" | sed "s/^/   $n: /"; done | head -12
    docker logs --since 24h "$proxy" 2>&1 | grep -F "$h" | grep -iE 'error|acme|certificate|unable' | tail -5 | cut -c1-260
  done
else echo "(no se encontró el proxy de Coolify)"; fi
echo
echo "== Comprobaciones dentro de la aplicación (solo lectura)"
for c in $(docker ps --format '{{.Names}}' | grep -iE '^web-|studio.*web'); do
  echo "-- $c"; docker exec "$c" php bin/health.php --deployment 2>&1 | grep -viE 'key|token|secret|password' | head -40
  docker exec "$c" php bin/credential-diagnose.php 2>&1 | head -40
done
echo
echo "== Vista pública"
for h in $HOSTS; do
  printf '%s · ' "$h"; curl -s -o /dev/null -w 'HTTP %{http_code} · ' --max-time 10 "https://$h/" ; curl -s --max-time 10 "https://$h/version.php" | head -c 300; echo
  echo | timeout 8 openssl s_client -connect "$h:443" -servername "$h" 2>/dev/null | openssl x509 -noout -subject -issuer -enddate 2>/dev/null | tr '\n' ' '; echo
done
