# Analítica multirred y facturación por transferencia

## Analítica orgánica

El sincronizador de métricas admite publicaciones confirmadas de Instagram (Login directo y Meta Graph), Facebook (objetos de la página conectada), TikTok (Display API, vídeos propios con ID público confirmado) y LinkedIn (estadísticas de publicaciones de perfiles personales autorizados). Conserva medidas individuales fechadas, distingue lectura parcial/no disponible y no inventa ceros. El panel Resultados filtra por tenant y permisos de marca, excluye el catálogo interno y muestra cobertura de lecturas. No suma alcances ni presenta métricas como equivalentes entre redes. Las páginas de empresa de LinkedIn y la analítica de contenido sin identificador remoto no quedan cubiertas.

Referencias de API:
- https://developers.facebook.com/docs/insights/overview
- https://developers.facebook.com/docs/graph-api/reference/insights/
- https://developers.tiktok.com/docs/en/tiktok-api-v2-video-query
- https://learn.microsoft.com/en-us/linkedin/marketing/community-management/members/post-statistics

En Coolify, STUDIO_ALLOW_METRICS=1 habilita el sincronizador existente. STUDIO_METRICS_OAUTH_NETWORKS es una lista separada por comas de redes cuyos permisos de lectura adicionales **ya han sido aprobados por el proveedor**: instagram,facebook,tiktok,linkedin. Por defecto está vacía y no modifica las autorizaciones de publicación existentes. Reconectar cada cuenta con consentimiento: Instagram directo necesita instagram_business_manage_insights, Facebook read_insights para estadísticas adicionales, TikTok video.list, LinkedIn r_member_postAnalytics. Instagram Unified depende de los permisos de la configuración aprobada de Meta. Los formatos, versiones y permisos determinan los datos disponibles. No se solicita acceso de escritura adicional, se activa gasto ni se publica por este cambio.

Validación: tests/metrics.php comprueba contratos con respuestas simuladas, tests/http/brand_access.php prueba aislamiento. Es necesaria una lectura con cada cuenta real autorizada antes de anunciar compatibilidad comercial.

## Cobro por transferencia

El modo sandbox permanece por defecto. El modo transfer ya existente puede configurarse de forma explícita desde Coolify: STUDIO_BILLING_MODE=transfer, STUDIO_BILLING_TRANSFER_IBAN, STUDIO_BILLING_ISSUER_NAME, STUDIO_BILLING_ISSUER_TAX_ID, STUDIO_BILLING_ISSUER_ADDRESS, STUDIO_BILLING_SERIES_PREFIX y STUDIO_BILLING_TRANSFER_CONFIRMED=1 tras revisión del titular y asesoría. STUDIO_BILLING_ENFORCE=1 es independiente: no activar límites sin planes reales configurados. No escribir datos privados en Git.

No se emiten nuevas facturas reales sin confirmación y un IBAN con formato y checksum válidos. Las suscripciones y derechos de uso de sandbox no habilitan un plan real. Las nuevas facturas incluyen los datos del emisor al emitirlas; las históricas mantienen el comportamiento anterior. El operador concilia la referencia bancaria y el importe exactos; nunca se inicia una transferencia automática. Se requiere revisión fiscal y restauración probada antes de cobrar. No se ha integrado una pasarela de tarjetas; elegir proveedor y utilizar su entorno de pruebas, con webhooks firmados y conciliación idempotente, es un proyecto separado.

Pruebas: tests/integration/billing.php usa exclusivamente datos de prueba, sin banco ni pasarela real. Ninguna configuración de producción se activa automáticamente.
