#!/bin/sh
# Smoke test: every public page responds without server errors for a logged-in owner.
# Usage: STUDIO_URL=http://127.0.0.1:8099 STUDIO_EMAIL=.. STUDIO_PASS=.. sh tests/browser/all-pages.sh
B=${STUDIO_URL:-http://127.0.0.1:8099}; J=$(mktemp); OUT=$(mktemp); fail=0
trap 'rm -f "$J" "$OUT"' EXIT HUP INT TERM
C=$(curl -s -c "$J" "$B/index.php" | grep -o 'name="csrf" value="[a-f0-9]*"' | head -1 | sed 's/.*value="//;s/"//')
curl -s -b "$J" -c "$J" -o /dev/null --data-urlencode "csrf=$C" --data-urlencode action=login --data-urlencode "email=$STUDIO_EMAIL" --data-urlencode "password=$STUDIO_PASS" "$B/index.php"
for p in index.php agents.php calendar.php publications.php resources.php series.php social-resources.php sticker-lab.php sound.php quick.php graphic-create.php image-studio.php image-engines.php; do
  code=$(curl -s -b "$J" -o "$OUT" -w "%{http_code}" "$B/$p")
  if [ "$code" != 200 ] || grep -q "Fatal error\|Warning:\|Notice:\|Deprecated:" "$OUT"; then echo "FAIL $p ($code)"; fail=1; else echo "ok - $p ($code)"; fi
done
exit "$fail"
