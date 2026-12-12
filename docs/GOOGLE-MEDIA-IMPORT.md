# Importación desde servicios externos

## Google Fotos: alcance y estado

El acceso «Abrir Google Fotos» de la biblioteca y de Inicio es una ayuda a la importación manual. No conecta cuentas ni descarga archivos por API. Las subidas pasan por la validación y almacenamiento privado de la marca activa.

Desde el 31 de marzo de 2025, no utilizar los permisos antiguos de Library API para recorrer la fototeca de una cuenta. Para selección explícita de fotos y vídeos personales, la integración adecuada es Google Photos Picker API, con el permiso mínimo https://www.googleapis.com/auth/photospicker.mediaitems.readonly.

Antes de habilitar OAuth en producción:

- Revisar y documentar el caso de uso según https://developers.google.com/photos/support/api-policy (en particular las restricciones de contenido no personal, publicidad, transferencias, entrenamiento, almacenamiento y acceso humano). No utilizar Google Fotos como almacén corporativo ni como fuente de un catálogo común.
- Registrar el cliente OAuth web en Google Cloud, habilitar Photos Picker API, configurar consentimiento, usuarios de prueba y redirecciones exactas de cada entorno. No añadir secretos al repositorio.
- Documentar finalidad, consentimiento afirmativo, eliminación de datos, cifrado en reposo y tránsito, gestión de claves y revocación. Verificar los requisitos de Google antes de activar la integración.
- Vincular cada sesión de selección al tenant, marca y usuario autorizados; no confiar en IDs recibidos desde el navegador. El superadministrador importa únicamente al espacio y marca seleccionados. No reutilizar datos importados entre clientes.
- Crear sesión Picker, abrir pickerUri en otra pestaña (no iframe), comprobar mediaItemsSet según pollingConfig, listar resultados paginados, mostrar selección y confirmar importación. Descargar bytes mediante OAuth desde los hosts oficiales, con límites de tamaño y tiempo, sin seguir redirecciones arbitrarias, y validar MIME real. Eliminar sesión y credenciales temporales al finalizar o cancelar.
- Conservar procedencia, deduplicación, autorización de uso y estado de importación. No enviar recursos importados a modelos externos ni entrenar modelos compartidos sin una evaluación específica del caso de uso; impedir usos no permitidos.
- Probar selección múltiple, cancelación, caducidad, desconexión, archivos grandes, errores de red, aislamiento y eliminación.

Referencias oficiales:
- https://developers.google.com/photos/support/updates
- https://developers.google.com/photos/picker/guides/sessions
- https://developers.google.com/photos/picker/guides/media-items
- https://developers.google.com/photos/overview/configure-your-app

Para documentos y archivos corporativos, evaluar Google Drive Picker con acceso a archivos explícitamente seleccionados, en una integración independiente y conforme a sus políticas. El almacenamiento privado de Creative Studio sigue siendo la fuente de los recursos de producción. No activar accesos externos ni gastos por defecto.
