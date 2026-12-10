#!/usr/bin/env bash
# Read-only engineering baseline. No model calls, dependency installation or deployment.
set -euo pipefail
cd "$(dirname "$0")/.."
printf 'Revision: '; git rev-parse HEAD
printf 'Branch: '; git branch --show-current
git status --short
command -v php >/dev/null || { echo 'BLOCKED: PHP unavailable'; exit 2; }
fail=0
count=0
while IFS= read -r -d '' file; do
  count=$((count+1))
  if ! php -l "$file" >/dev/null; then printf 'FAIL: %s\n' "$file"; fail=$((fail+1)); fi
done < <(git ls-files -z -- '*.php')
printf 'PHP syntax: %s checked, %s failed\n' "$count" "$fail"
if (( fail > 0 )); then exit 1; fi
git diff --check
echo 'PASS: static PHP baseline only; functional tests and model inference not verified.'
