# Puesta en servicio en Contabo / Coolify

## Entornos
- `develop`: desarrollo local e integración (WSL/Docker, `http://localhost:8094`).
- `main`: preproducción y aceptación actual en `https://studio-dev.eveliax.com` (Contabo/Coolify), con proyecto y volúmenes independientes.
- `production`: producción comercial definitiva en `https://studio.eveliax.com`, con su propia base de datos, almacenamiento y credenciales. No desplegar ni promover durante la aceptación actual sin autorización expresa.
- Ambas aplicaciones pueden compartir la red privada eveliax-ai y los motores propios. No deben compartir el volumen studio-state ni studio-db. No publicar los puertos de la base de datos ni de los motores.
- Conservar el servicio y volúmenes actuales; no ejecutar docker compose down -v. Usar un puerto de host diferente para cada entorno si se necesita acceso directo.

Las pruebas remotas actuales se realizan en `studio-dev.eveliax.com` y deben acreditar la rama `main` y su SHA. Un fallo del dominio comercial no bloquea la aceptación de preproducción. Las ramas `gpu-voice`, `gpu-video`, `gpu-music` y `gpu-sfx` son referencias de publicación de workers utilizadas por `bin/gpu-release.sh`; no eliminarlas mientras existan builds que dependan de ellas. Eliminar ramas de trabajo ya integradas cuando ningún agente las esté utilizando; revisar los cambios exclusivos antes de cerrar una rama o PR.

## Variables del servicio
Configurar compose.coolify.yml y las variables privadas existentes, incluida la URL HTTPS exacta de cada entorno. Para producción de propuestas: STUDIO_WORKER_ENABLED=1, STUDIO_PROPOSALS_AUTO_REFILL=1. Para las rutas de texto, STUDIO_AI_EXECUTION_POLICY=self_hosted o auto según disponibilidad y autorización de proveedores. STUDIO_ALLOW_API=1 cuando se quiere usar las rutas habilitadas; STUDIO_MONTHLY_API_CALLS según la cuota elegida. STUDIO_OLLAMA_CONFIRMED=1 solo si la instalación propia realmente está autorizada. STUDIO_GENERATION_FREE_ONLY=0 permite las operaciones previamente autorizadas por SpendGuard y el presupuesto; no crea autorizaciones. STUDIO_ALLOW_PUBLISH=0 durante la aceptación, y 1 al habilitar la publicación real en la cuenta correcta.
La salud del worker ahora requiere actividad reciente; no basta con que el contenedor esté arrancado.

## Datos
Antes de actualizar cada entorno, exportar la base de datos de esa instalación y copiar el volumen studio-state. Conservar STUDIO_OAUTH_ENCRYPTION_KEY y STUDIO_MEDIA_SIGNING_KEY de la instalación que se migra; no regenerar las claves al trasladar datos. Si se importa desde el MySQL local 8 a MariaDB, probar primero la restauración en preproducción (collations, JSON y tipos pueden diferir). No copiar una BD local encima de datos de clientes. Tras restaurar, comprobar migraciones y recursos, y que los archivos pertenecen a www-data. El servicio web aplica bin/migrate.php antes de arrancar Apache. No ejecutar bin/install.php en una BD existente.

## Aceptación y promoción
Desplegar primero main con el código validado de develop; verificar acceso, actividad del worker, cola de producción y una pieza real (crear, editar, descargar). Validar OAuth y publicar una pieza autorizada en la cuenta de aceptación. No considerar apto un entorno solo por el estado HTTP o por pruebas simuladas. Tras la aceptación, promover ese mismo commit a production; no copiar la BD de preproducción a producción. Registrar el SHA desplegado y mantener una copia restaurable de los datos para rollback. Revisar la aprobación de las plataformas sociales para usuarios externos antes de abrir el servicio a clientes.

## Verificar el commit desplegado

Cada imagen registra el commit y la rama que Coolify le pasa (`SOURCE_COMMIT`, `COOLIFY_BRANCH`) en `build-info.json`. Comprobación pública, sin sesión ni datos sensibles:

    curl -fsS https://studio-dev.eveliax.com/version.php
    # {"version":"2026.12.15+abc1234","commit":"…","branch":"main","built_at":"…","source":"build"}

`source` = `build` (sellado en la imagen), `environment` (variable de ejecución) o `unknown`. Si aparece `unknown`, activa en Coolify «Include Source Commit in Build» para ese recurso y vuelve a desplegar. Compara `commit` con `git rev-parse origin/<rama>` antes de declarar un despliegue como actualizado. El resumen de Superadministración muestra el mismo dato.

## Copias de seguridad (servicio `backup` de compose.coolify.yml)
- Volcado diario de la base `studio` al volumen `studio-backups`, retención `STUDIO_BACKUP_KEEP_DAYS` (14 por defecto).
- Cada volcado se restaura de prueba en `studio_restore_check` y solo cuenta como válido si reproduce el esquema; `LAST_OK` guarda el último correcto y el healthcheck falla si tiene más de un intervalo + 2 h.
- Solo conecta a direcciones privadas de la red de compose: con la base caída, el nombre `db` puede resolverse fuera.
- Restaurar: `gunzip -c /backups/studio-<fecha>.sql.gz | mariadb -h db -uroot studio` (desde el contenedor `backup`, con la web parada).
- Pendiente: copia fuera del servidor (necesita un destino y credenciales del propietario) y copia del volumen `studio-state` (medios).
