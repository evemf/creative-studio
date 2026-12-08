# Consolidación — alcance y pruebas

Base: creative-studio-social-produccion.zip. Sin dependencias nuevas, sin contratación ni llamadas a proveedores.

## Cambios
- Facebook: enlace HTTPS nativo en publicaciones de feed sin adjuntos; rechazo explícito de combinaciones no implementadas antes de programar y enviar.
- Instagram, TikTok y LinkedIn: los enlaces interactivos y encuestas no implementados siguen requiriendo asistencia.
- OAuth: comprobar rol administrador también al regresar del proveedor, no solamente al iniciar la autorización.
- TikTok: respetar allow_publish incluso en invocación directa; recuperar envíos abandonados como inciertos, nunca reintentar automáticamente.

## Alcance
Instagram, Facebook, TikTok y LinkedIn. WhatsApp Business queda pendiente de evaluar costes y permisos. No añadir redes nuevas. Los módulos anteriores se conservan. LinkedIn sigue limitado a texto. No se han completado webhooks, CRM, automatizaciones conversacionales, inferencia neuronal ni edición multipista libre.

## Instalación
Respaldar archivos y base de datos. Descomprimir sobre la instalación existente sin sustituir config.php ni datos. Ejecutar php bin/preflight.php, php bin/migrate.php y bash bin/audit-local.sh. Para navegador: bash bin/audit-local.sh --browser. Mantener allow_publish=false hasta probar las cuentas y permisos reales. No activar rutas facturables sin autorización.

## Pruebas
Ver AUDITORIA-CONSOLIDACION.txt. Las pruebas de adaptadores usan datos ficticios; no confirman publicación remota. La falta de extensiones PHP y MySQL aislado impide certificar producción.
