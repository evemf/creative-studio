# OVH production deployment
Keep the existing local MySQL database and config.php unchanged. Do not run compose.runtime.yml locally.
Production uses a separate checkout and separate secrets. Before migrating data, verify MySQL 8.4 to MariaDB 10.11 compatibility; do not import blindly. Preserve encryption/signing keys for existing encrypted credentials and copy private media securely.
On the VPS install Docker Engine and Compose v2, configure SSH keys and firewall, and clone the repository. Follow bin/runtime-init.sh only for a fresh database. Use compose.runtime.yml with the production override below from the repository root.
Start web only, verify login, migrations, backup and restore, HTTPS and tenant isolation. Keep automation disabled until acceptance tests pass. Do not publish or authorize paid compute during testing.
Use an existing reverse proxy (Coolify or Caddy), not two competing proxies. The web port remains loopback-only for a host proxy. For Coolify container networking configure a dedicated shared proxy network instead; not supplied here.
Commands:
  docker compose -f compose.runtime.yml -f deploy/production/compose.yml config --quiet
  docker compose -f compose.runtime.yml -f deploy/production/compose.yml up -d web
  docker compose -f compose.runtime.yml -f deploy/production/compose.yml ps
After explicit approval and validation add --profile automation and start worker. Do not use down -v.
Deploy other projects in separate compose projects with separate databases, credentials and resource limits. Migrate one at a time; retain CDMON until DNS, mail and backups are verified.
