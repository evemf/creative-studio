# Entorno reproducible — candidato a producción

Esta entrega añade un entorno Docker independiente; no sustituye automáticamente la instalación existente. No ejecutar contra la base de datos actual sin copia y ensayo de restauración. Docker no estaba disponible en el entorno de creación del ZIP: la imagen y la integración MySQL deben verificarse en el equipo de destino.

## Instalación limpia de prueba (WSL)

Extraer en una carpeta nueva. Docker Compose v2 y OpenSSL requeridos.

```sh
sh bin/runtime-init.sh
# Solo si el script indica que no pudo asignar el grupo:
sudo chgrp 33 runtime-config runtime-config/config.php
docker compose --env-file .env.runtime -f compose.runtime.yml up -d --build web
docker compose --env-file .env.runtime -f compose.runtime.yml exec web php bin/preflight.php
docker compose --env-file .env.runtime -f compose.runtime.yml exec web php bin/install.php
```

Abrir http://localhost:8094. No exponer este puerto a Internet. Si ya está ocupado, detener el entorno anterior sin borrar sus datos. La contraseña del administrador se introduce en terminal privada; no se imprime en logs del servicio. No usar `bin/install.php` para actualizar una base existente.

## Pruebas aisladas

```sh
docker compose --env-file .env.runtime -f compose.runtime.yml exec web php bin/audit.php
```

Este comando prueba GD y demás extensiones, pero exige una base desechable `_test` para completar la auditoría. Para ello, desde la raíz, levantar `docker-compose.test.yml` y ejecutar `sh bin/test.sh` con PHP y Node locales completos; nunca apuntar las pruebas a producción. La suite elimina tablas de la base de pruebas. No se debe interpretar un bloqueo como éxito.

## Automatización

Después de instalar y verificar la configuración:

```sh
docker compose --env-file .env.runtime -f compose.runtime.yml --profile automation up -d worker
docker compose --env-file .env.runtime -f compose.runtime.yml logs -f worker
```

El supervisor ejecuta las colas existentes, y publicación, métricas y facturación solo si se habilitan sus opciones. `runtime_billing_enabled` es un interruptor adicional (por defecto falso). Los procesos son secuenciales y un trabajo lento puede retrasar los demás; para alto volumen separar servicios y medir tiempos. Reiniciar worker tras modificar configuración. No hay GPU ni API externa activadas por defecto. eSpeak es una voz sintética básica, no una locución premium.

## Producción

Usar proxy TLS, dominio real en public_url, cookie secure bajo HTTPS, copias cifradas de base, configuración y volumen studio-state, restauración ensayada, monitorización y actualización de imágenes. No usar Docker en hosting compartido sin soporte: contratar o utilizar un servidor compatible solo tras autorización. Las etiquetas de imágenes base deben fijarse a digest después de construir y revisar vulnerabilidades. No se ha hecho despliegue ni escaneo de seguridad en vivo.

## Política comercial y legal (lista de aceptación, no certificación)

- Revisar licencia exacta de cada checkpoint, LoRA, voz, fuente, música y recurso; guardar versión, URL, licencia y evidencia de derechos. No habilitar un modelo por el mero hecho de estar descargable. Candidatos: FLUX.1-schnell, Qwen, Whisper, Kokoro; comprobar versión y condiciones concretas antes de activarlos.
- Registrar origen de contenido generado, consentimiento de voz/imagen, retención, borrado y exportación por cliente. Aplicar RGPD, contratos de encargado y transferencias internacionales cuando corresponda.
- Revisar artículo 50 AI Act y mecanismos de marcado legible por máquina, avisos de interacción con IA y divulgación aplicable. La estética natural no exime de transparencia. https://digital-strategy.ec.europa.eu/en/faqs/transparency-obligations-under-article-50-ai-act
- Solo APIs sociales oficiales y permisos aprobados; no automatizar sesiones de usuario ni evadir límites.
- Transferencia bancaria con conciliación manual existente. No almacenar tarjetas; pasarelas reales y webhooks firmados pendientes. Revisar facturación española con asesoría fiscal antes de emitir facturas reales.
- Probar aislamiento entre clientes, restauración, concurrencia, publicación real y producción multimedia de extremo a extremo antes de aceptar clientes de pago.

## Resultado de esta entrega

Entorno, supervisor y configuración inicial nuevos. No se han descargado pesos, activado GPU, contratado proveedores ni modificado el repositorio remoto. No se ha certificado producción. Consultar AUDITORIA-RUNTIME.txt.
