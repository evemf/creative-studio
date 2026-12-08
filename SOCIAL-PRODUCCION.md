# Redes sociales: actualización acumulativa

Ejecutar `php bin/migrate.php` antes de usar la interfaz. Mantener config.php, base de datos y recursos privados. Hacer copia de seguridad antes de actualizar.

- Conexiones existentes: Meta mediante Facebook Login, TikTok y LinkedIn. Configuración central en CONFIGURACION.md.
- Registrar aplicación Meta, HTTPS, callback exacto mostrado en Conexiones, política de privacidad y eliminación de datos; solicitar revisión de permisos y verificar con cuenta profesional real.
- Diagnóstico nuevo: consulta de identidad de cuenta Meta, no certifica permisos de publicación. No realiza publicaciones.
- Publicaciones: guardar metadatos antes de programar. Ubicación por ID numérico y colaboradores se incluyen en el contenedor Instagram feed; compatibilidad real pendiente de prueba con API. Encuestas y enlaces se preparan manualmente; no se omiten silenciosamente en el worker.
- Publicación asistida: descarga de recursos y texto, sin publicación automática ni confirmación de estado. No hay Web Push ni PWA nueva en esta entrega.
- Guía de conexión textual integrada. Capturas reales, Instagram Login directo, búsqueda de ubicaciones, validación granular de permisos, webhooks y UTM quedan pendientes.
- Mantener allow_publish desactivado hasta validar cuenta, permisos y medios HTTPS; probar primero con cuenta de prueba. No se han ejecutado llamadas externas ni contratado recursos.
- Pruebas: `php tests/social_publishing.php`, `php tests/instagram.php`, `php tests/meta_media.php`, `php tests/audiovisual_controls.php`. Son pruebas locales/simuladas, no certificación Meta ni prueba MySQL.
