#!/bin/sh
# No external provider calls: isolated integration fixtures only.
set -eu
cd "$(dirname "$0")/.."
: "${STUDIO_TEST_DSN:?Set dedicated disposable test DSN ending in _test}"
: "${STUDIO_TEST_USER:?Set test database user}"
: "${STUDIO_TEST_PASS:?Set test database password}"
sh bin/test.sh --browser
printf '%s\n' 'Local release checks passed. External provider acceptance and commercial readiness are NOT certified by these tests.'
