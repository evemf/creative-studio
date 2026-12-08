#!/usr/bin/env bash
# Read-only local readiness check; never downloads models or invokes paid APIs.
set -u
cd "$(dirname "$0")/.."
failed=0
for cmd in php node ffmpeg ffprobe; do
  if command -v "$cmd" >/dev/null; then echo "OK $cmd"; else echo "BLOCKED $cmd"; failed=1; fi
done
php bin/preflight.php || failed=1
if command -v docker >/dev/null && docker compose version >/dev/null 2>&1; then echo 'OK Docker Compose (test database only)'; else echo 'BLOCKED Docker Compose (or configure isolated STUDIO_TEST_DSN)'; fi
printf '%s\n' 'NOT CERTIFIED: real inference, social publishing, payment processing, model licences and production load.'
exit "$failed"
