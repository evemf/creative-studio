#!/bin/sh
set -eu
cd "$(dirname "$0")/.."
command -v openssl >/dev/null
umask 077
if [ -e .env.runtime ] || [ -e runtime-config ]; then echo 'Configuración existente: no se sobrescribe.'; exit 1; fi
mkdir runtime-config
DB=$(openssl rand -hex 32)
ROOT=$(openssl rand -hex 32)
SIGN=$(openssl rand -hex 32)
ENC=$(openssl rand -base64 32)
WEBHOOK=$(openssl rand -hex 32)
printf 'STUDIO_DB_PASSWORD=%s\nSTUDIO_DB_ROOT_PASSWORD=%s\n' "$DB" "$ROOT" > .env.runtime
cat > runtime-config/config.php <<PHP
<?php
return array_replace(require '/app/config.example.php', [
 'dsn'=>'mysql:host=db;dbname=studio;charset=utf8mb4', 'user'=>'studio', 'password'=>'$DB',
 'public_url'=>'http://localhost:8094', 'media_signing_key'=>'$SIGN', 'oauth_encryption_key'=>'$ENC',
 'billing_webhook_secret'=>'$WEBHOOK', 'asset_root'=>'/state/assets', 'voice_root'=>'/state/voices',
 'allow_media_conversion'=>true, 'allow_local_narration'=>true, 'local_narration_binary'=>'/usr/bin/espeak-ng',
 'allow_educational_render'=>true, 'allow_autonomous_render'=>true,
]);
PHP
# Container www-data must read the configuration. Numeric group is Debian www-data.
if ! chgrp 33 runtime-config runtime-config/config.php; then echo 'Ejecuta sudo chgrp 33 runtime-config runtime-config/config.php antes de arrancar.'; fi
chmod 750 runtime-config
chmod 640 runtime-config/config.php
echo 'Configuración creada. No se han contratado servicios.'
