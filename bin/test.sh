#!/bin/sh
# Full local verification against the disposable database of docker-compose.test.yml.
#   sh bin/test.sh            unit + integration + HTTP suites
#   sh bin/test.sh --browser  also the Playwright/Chrome suites
set -eu
unset STUDIO_CONFIG STUDIO_CAMPAIGN_SETTINGS
cd "$(dirname "$0")/.."
if [ -z "${STUDIO_TEST_DSN:-}" ]; then
    docker compose -p creative-studio-tests -f docker-compose.test.yml up -d --wait --wait-timeout 180
    trap 'docker compose -p creative-studio-tests -f docker-compose.test.yml stop db-test >/dev/null' EXIT
    STUDIO_TEST_DSN='mysql:host=127.0.0.1;port=3307;dbname=studio_test;charset=utf8mb4'
fi
: "${STUDIO_TEST_USER:=studio}"
: "${STUDIO_TEST_PASS:=studio_pw}"
export STUDIO_TEST_DSN STUDIO_TEST_USER STUDIO_TEST_PASS
for f in $(find src public bin migrations tests -name '*.php'); do php -l "$f" >/dev/null || { echo "Sintaxis PHP: $f"; exit 1; }; done
for f in public/*.js; do node --check "$f" || { echo "Sintaxis JS: $f"; exit 1; }; done
php bin/audit.php
if [ "${1:-}" = "--browser" ]; then php tests/browser/run.php; fi
