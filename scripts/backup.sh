#!/usr/bin/env bash
set -euo pipefail
cd "$(dirname "$0")/.."
umask 077
mkdir -p backups
stamp=$(date -u +%Y%m%dT%H%M%SZ)
# Stop writers to obtain a consistent database and media snapshot.
docker compose stop scheduler web
trap 'docker compose start web scheduler' EXIT
docker compose run --rm --no-deps -T --entrypoint tar web -czf - -C /data . > "backups/data-$stamp.tar.gz.partial"
tar -tzf "backups/data-$stamp.tar.gz.partial" >/dev/null
mv "backups/data-$stamp.tar.gz.partial" "backups/data-$stamp.tar.gz"
cp .env "backups/config-$stamp.secret"
sha256sum "backups/data-$stamp.tar.gz" > "backups/data-$stamp.tar.gz.sha256"
echo "Backup: backups/data-$stamp.tar.gz (keep config secret separately and securely)"
