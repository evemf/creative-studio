# Flujo editorial de Creative Studio

## Separación de responsabilidades

- **Recursos**: originales de biblioteca (fotografías, ilustraciones, clips, sonidos, fondos, secuencias) con derechos, procedencia, metadatos y huella. No constituyen una publicación.
- **Plantillas**: documentos editables de composición, tipografía y movimiento. Los datos de muestra sirven para entender el diseño, no para alimentar las propuestas de los clientes.
- **Propuestas globales**: recetas editoriales generadas a partir de originales autorizados o de producción neuronal aislada. Copy, mensaje visible y resultado renderizado forman una unidad. Las imágenes decorativas antiguas no se admiten como publicaciones; el worker puede recuperar sus originales cuando ha verificado el origen y los derechos.
- **Propuestas privadas**: se planifican desde la descripción, los campos semánticos, los intereses, exclusiones, idioma, recursos, objetivos, preferencias y kit de la marca. Se prioriza la información actual frente a los favoritos históricos. Los borradores/guardados no se alteran.

## Contrato de generación

1. Un lote determina formato, plataforma, foco y, si se ha seleccionado, tipo editorial. No genera titulares ni captions estáticos.
2. El editor textual genera una idea concreta, caption, titular, mensaje visible, dirección fotográfica y audiovisual; se comprueba idioma, exclusiones, relación con el nicho y duplicados. Sin motor o copy válido, el lote conserva sus diagnósticos y solo continúa con las piezas admitidas.
3. Los recursos se seleccionan por relevancia y aislamiento o se generan con los motores autorizados. El documento de composición conserva el original, el titular y el cuerpo como capas separadas. Vídeo real requiere movimiento; no se sustituye por una foto con zoom.
4. La admisión global exige prueba de renderizado de texto editorial, además de origen, derechos y QA audiovisual. No se publica automáticamente. La revisión humana continúa siendo necesaria para derechos, afirmaciones y calidad estética.
5. Cada pieza privada automática lleva la firma de los datos editoriales de la marca. Al cambiar la marca se retiran del inventario y galería las sugerencias automáticas desactualizadas; los contenidos guardados y utilizados se preservan.

## Configuración e inferencia

Los campos de negocio, voz y estilo dependen de BrandSemantics; la identidad visual vive en el kit y los perfiles sociales en el perfil. El trabajador de inferencia procesa únicamente solicitudes explícitas, con un motor de texto propio o gratuito autorizado. Las sugerencias nunca modifican la marca sin aceptar una decisión; las afirmaciones comerciales no son inferibles. Si la marca cambia durante la solicitud, se descarta la inferencia desactualizada.

El worker mantiene una reserva limitada de propuestas por formato, con un único lote activo por marca y límites diarios. La política de gasto no cambia: los modelos facturables siguen sujetos a las autorizaciones y presupuestos existentes; la inferencia de identidad nunca usa una ruta facturable. Búsqueda externa de stock limitada a categorías públicas, no a datos privados.

Pruebas: `php tests/brand_semantics.php`, `php tests/proposal_context.php`, `php tests/proposal_editorial.php`, `php tests/proposal_composition.php`, `php tests/catalogue_admission.php`. La CI ejecuta además pruebas de base de datos, navegador y seguridad. La prueba visual de un lote real de cada marca es independiente de las fixtures de CI.
