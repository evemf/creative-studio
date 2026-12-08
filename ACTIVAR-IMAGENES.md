# Activar imágenes automáticas

Instalación habitual: `php bin/campaign-images.php on` desde la raíz.

Runtime: ejecutar `docker compose --env-file .env.runtime -f compose.runtime.yml run --rm --no-deps -v "$PWD/runtime-config:/config:rw" --user root web php bin/campaign-images.php on` y reiniciar worker. Reconstruir la imagen web antes de ejecutar el comando tras actualizar código.

Sustituir `on` por `off` o `status` para desactivar o consultar. El ajuste privado no contiene credenciales y no se versiona. No modifica config.php. No instala motores ni genera imágenes durante la configuración. Las tareas posteriores requieren motor autorizado y worker activo.
