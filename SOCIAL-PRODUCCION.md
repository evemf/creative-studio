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

## Publicidad Meta: simulación y conexión de estadísticas

La vista en redes permite activar **Simular anuncio Meta** desde los editores de diseño y vídeo, las propuestas compatibles y la revisión de publicación. Es una simulación local, no una previsualización devuelta por Meta. Los textos publicitarios, CTA y ubicaciones no modifican el borrador orgánico ni se guardan todavía como campaña publicitaria. La disponibilidad de cada ubicación depende del objetivo, formato, cuenta y reglas de Meta.

### Configuración del operador (Coolify)

1. En https://developers.facebook.com/apps/ selecciona la app de este entorno y habilita Marketing API y Facebook Login for Business.
2. Crea una configuración específica para lectura de Ads, token de usuario, permiso ads_read. No añadas ads_management a esta configuración. Si una app existente concede escritura al mismo usuario, usa una aplicación de prueba separada o revisa los permisos antes de conectar.
3. En las URLs de retorno válidas de OAuth añade la URL que aparece en Administración global → Integraciones → Meta Ads:
   - producción: https://studio.eveliax.com/meta-ads-connect.php
   - preproducción: https://studio-dev.eveliax.com/meta-ads-connect.php
4. Configura de forma privada en Coolify: STUDIO_META_APP_ID, STUDIO_META_APP_SECRET, STUDIO_META_GRAPH_VERSION (versión admitida y probada), STUDIO_META_ADS_CONFIG_ID (ID de la configuración de Login for Business), STUDIO_PUBLIC_URL y STUDIO_OAUTH_ENCRYPTION_KEY. No regeneres la clave de cifrado de un entorno que ya tiene cuentas guardadas.
5. Redeploy del entorno correspondiente. La migración crea meta_ads_connections. Comprueba el estado en Integraciones.
6. Con un usuario de prueba autorizado por Meta, abre Redes sociales → marca → Conectar cuenta publicitaria, inicia sesión y confirma la cuenta. Verifica las estadísticas con el especialista de publicidad configurado para Ollama local.
7. Para clientes externos solicita los permisos de acceso avanzado y las verificaciones de negocio / proveedor tecnológico que Meta exija; completa revisión de app, política de privacidad, eliminación de datos y prueba real.

La conexión usa solo lectura y no acepta un token con ads_management. Se almacena cifrada y aislada por marca. Si caduca, el cliente debe volver a conectar. Desconectar impide volver a utilizar una credencial heredada para esa marca. No se almacenan ni muestran tokens en el navegador; nunca solicitar claves del cliente. El agente de publicidad requiere Ollama local para datos privados. No se activa STUDIO_ALLOW_PUBLISH automáticamente. La publicación orgánica y la publicidad de pago son flujos distintos. La activación de anuncios se realiza en Ads Manager hasta desarrollar y validar un flujo de escritura con autorización económica explícita.

La vista de anuncio conserva los campos y la ubicación al alternar entre simulación orgánica y publicitaria dentro de la misma ventana. **Descargar ficha del anuncio** exporta un JSON local (no es una campaña creada en Meta). En Conexiones, **Comprobar acceso publicitario** verifica el permiso de lectura y la identidad de la cuenta mediante la API, con un límite de una comprobación por minuto. No verifica la publicación ni la gestión de campañas.
