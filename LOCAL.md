# Creative Studio: instalación local ligera y aceptación

Este proyecto conserva PHP/MySQL y los adaptadores existentes. No necesita instalar modelos ni Python en el portátil para ejecutar la aplicación. Los modelos locales son opcionales; no ejecutar setup-local-image.sh ni image-service.sh up para el perfil remoto.

## Actualización
Antes de sobrescribir, guarda cambios Git y copia de seguridad de configuración, base de datos y recursos privados. El ZIP no incluye config.php ni datos. Desde la raíz:

```bash
php bin/preflight.php
php bin/migrate.php
bash bin/audit-local.sh
```

La auditoría usa MariaDB desechable en Docker (puerto 3307), no la base de datos de la aplicación. Si no se configura un worker neuronal, la prueba de inferencia queda BLOCKED deliberadamente. No se convierte en PASS. No se descargan modelos ni se crean recursos de pago. Docker puede descargar la imagen de MariaDB.

## Motor de imagen remoto (sin GPU local)
El worker CPU existente admite HTTPS y token. Desplegar gpu-workers/image en un host Docker sin facturación externa (por ejemplo HF Spaces CPU basic si el plan y privacidad lo permiten). Seguir su README; comprobar condiciones de privacidad antes de enviar datos de clientes. Configurar el motor desde Motores de imagen con URL, token y declaración de coste real. No declarar hardware alquilado como gratuito.

Para verificar inferencia real con imágenes sintéticas y base de datos aislada, usar un endpoint gratuito de pruebas:

```bash
export STUDIO_TEST_IMAGE_URL=https://TU-ENDPOINT.hf.space
read -rs -p 'Token del worker: ' STUDIO_TEST_IMAGE_TOKEN; echo
export STUDIO_TEST_IMAGE_TOKEN
export STUDIO_TEST_IMAGE_FREE_CONFIRMED=yes # solo si se ha comprobado que no factura
bash bin/audit-local.sh
unset STUDIO_TEST_IMAGE_TOKEN STUDIO_TEST_IMAGE_URL STUDIO_TEST_IMAGE_FREE_CONFIRMED
```

## Servicios existentes
- Cloudflare Workers AI: generación y edición de imágenes; configurar plan gratuito y cuota real en Motores de imagen.
- RunPod Serverless: el adaptador actual soporta voz, no generación general de imagen/vídeo. Ver gpu-workers/voice/README.md. No contratar hasta verificar presupuesto, licencia y configuración; la auditoría no prueba síntesis remota.
- ComfyUI: la política actual bloquea hardware facturable. No eludirla con declaraciones falsas.
- Texto: configurar proveedor y modelo desde el catálogo existente; no asumir que las pruebas simuladas validan el proveedor.
- FFmpeg y eSpeak: procesamiento local, sin modelos pesados. eSpeak no equivale a voz neuronal profesional.

Para servir la aplicación en desarrollo, conservar el método de arranque existente; si no hay servidor web local, `php -S 127.0.0.1:8094 -t public` (solo desarrollo). El worker PHP se ejecuta en otra terminal con `php bin/worker.php` cuando se desee procesar colas; puede enviar trabajos previamente autorizados. No ejecutarlo hasta revisar `php bin/spend.php status` y la configuración de proveedores.

No se certifica producción ni publicación real. No se añade un nuevo producto ni se aprovisiona infraestructura.
