#!/usr/bin/env bash
set -euo pipefail
cd "$(dirname "$0")/.."
: "${STUDIO_TEST_DSN:?Configure isolated test database}" "${STUDIO_TEST_USER:?}" "${STUDIO_TEST_PASS:?}"
[[ "$STUDIO_TEST_DSN" =~ (^mysql:|\;)dbname=[a-zA-Z0-9_]*_test(\;|$) ]] || exit 1
root=$(pwd); tmp=$(mktemp -d); pid=''; trap 'if [[ -n "$pid" ]]; then kill "$pid" 2>/dev/null || true; fi; rm -rf "$tmp"' EXIT
cp -a public src bin migrations tests schema.sql config.example.php "$tmp/"
export STUDIO_EMAIL=browser@example.test STUDIO_PASS=$(openssl rand -hex 24) STUDIO_URL=http://127.0.0.1:8099
php -r '$c=require $argv[1]."/config.example.php"; $c["dsn"]=getenv("STUDIO_TEST_DSN");$c["user"]=getenv("STUDIO_TEST_USER");$c["password"]=getenv("STUDIO_TEST_PASS");$c["public_url"]=getenv("STUDIO_URL");$c["allow_api"]=false;$c["allow_publish"]=false;file_put_contents($argv[1]."/config.php","<?php return ".var_export($c,true).";");' "$tmp"
php "$tmp/tests/browser/seed.php"
php -S 127.0.0.1:8099 -t "$tmp/public" > "$tmp/server.log" 2>&1 & pid=$!
sleep 1; kill -0 "$pid"
export NODE_PATH="${NODE_PATH:-$HOME/Tools/creative-studio-testing/node_modules}"
node "$tmp/tests/browser/office.cjs"
