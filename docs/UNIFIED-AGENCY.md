# Agencia integrada: entrega y estudios independientes

- El encargo y sus dependencias viven en el orquestador existente.
- El supervisor separa dos procesos de campaña y dos de especialistas, configurables mediante el entorno. Los límites de recursos y las autorizaciones de cómputo existentes siguen vigentes.
- El panel de campaña resuelve los vínculos persistidos de cada pieza, propuesta, publicación y recurso. No interpreta un ID de campaña como ID de publicación.
- Los editores siguen disponibles por separado. Cuando el proyecto tiene un origen persistido se ofrece navegación de vuelta a su campaña. No se asigna un origen por coincidencia de IDs.
- Preparar un vídeo de una campaña aprobada usa el recurso MP4 existente y crea un borrador idempotente. No publica, programa, solicita GPU ni vuelve a generar.
- Los permisos de marca se aplican también a las rutas de edición y exportación.

## Verificación

Las pruebas de runtime y del flujo HTTP de campaña, junto con las de acceso por marca, deben pasar antes de promover la rama. La validación en Contabo y las pruebas reales de motores audiovisuales, calidad creativa y publicaciones siguen siendo necesarias: el código y los fixtures no certifican un resultado multimedia profesional ni la capacidad de inferencia real del servidor.
