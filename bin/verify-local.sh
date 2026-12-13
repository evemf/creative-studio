#!/bin/sh
# Run only against the dedicated disposable test database.
set -eu
cd "$(dirname "$0")/.."
php -r 'foreach(["mbstring","pdo_mysql","curl","sodium","fileinfo"] as $e)if(!extension_loaded($e)){fwrite(STDERR,"Missing PHP extension: $e\n");$bad=true;}exit(empty($bad)?0:1);'
# test.sh owns the lifecycle of the disposable test database.
exec sh bin/test.sh "$@"
