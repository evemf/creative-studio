# Preparación de la instalación

Actualización acumulativa de Dirección artística. Nuevo diagnóstico de solo lectura en Configuración → Preparación del sistema (superadministración). No activa servicios ni muestra secretos.

1. Copiar base de datos, config.php y almacenamiento privado antes de actualizar.
2. Ejecutar php bin/preflight.php y php bin/migrate.php.
3. Revisar readiness.php. Las claves existentes deben conservarse; sustituirlas puede invalidar tokens y enlaces firmados.
4. Configurar motores propios en image-engines.php y proveedores. Mantener generation_free_only=true mientras no exista autorización y límite verificable. Un servidor propio también tiene costes de infraestructura.
5. Revisar conexiones sociales y realizar pruebas autorizadas antes de activar allow_publish.
6. Facturación: sandbox por defecto; no existe pasarela de cobro real certificada. No activar cobros basándose en esta entrega.
7. Ejecutar pruebas en base aislada con bin/test.sh --browser. No usar la base de producción.

AUDITORIA-RELEASE.txt contiene la salida real de la auditoría. El diagnóstico comprueba formato de claves, HTTPS, migraciones y política configurada, no funcionamiento de modelos ni validez de credenciales externas. No se han modificado los agentes ni la automatización creativa en esta revisión.
