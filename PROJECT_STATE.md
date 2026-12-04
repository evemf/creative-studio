# Estado 0.8.0
Entrega incremental, no certificada para producción. Conserva la interfaz y flujos de 0.7.0.
- Ollama y descarga de Qwen declarados en Compose; no ejecutados aquí.
- FFmpeg/Pillow: generación de stories y reels probada por tests.
- eSpeak NG: narración CPU y subtítulos segmentados, activables; no equivalen a voz natural ni storytelling multiescena. No probado aquí con el binario.
- ComfyUI: adaptador HTTP para fondos cuando no hay foto; requiere instancia, modelo y workflow API suministrados por operador. No probado contra instancia real.
- SearXNG: adaptador de búsqueda opcional; requiere instancia con JSON habilitado.
- Postiz: conserva adaptador de programación manual con aprobación; requiere instancia y cuentas autorizadas. No se verificó publicación real. TikTok requiere intervención.
- Sin acceso aislado por cliente: solo administrador. No entregar acceso a Óscar sin implementar autorización por marca.
- Pendientes: analítica real, publicación semanal desatendida, voces naturales, múltiples escenas, instalación completa de servicios opcionales, pruebas de seguridad y despliegue.

## v0.9.0 — acceso de clientes
- Tabla aditiva brand_members, sin eliminar datos anteriores; se crea al iniciar.
- Alta y revocación de acceso desde Equipo y accesos (administrador).
- Consultas de marcas, recursos, campañas, contenidos y ejecuciones filtradas por membresía. Publicación externa y configuración reservadas al administrador.
- Prueba funcional de aislamiento, acceso directo a contenido y revocación.
- Pendientes: auditoría de seguridad completa, limitación de peticiones, recuperación de contraseña, publicación real, instalación de servicios opcionales y validación Docker. No es una certificación de producción.

### v0.10.0
Tres escenas reales concatenadas con FFmpeg, narración segmentada opcional, adaptador Piper opcional. 13 pruebas superadas, incluyendo síntesis WAV y montaje MP4 de tres escenas sin voz. No se ha probado Piper ni el despliegue Docker ni las redes sociales. No es una versión definitiva.

### v0.11.0
- SearXNG en Compose, formato JSON habilitado; Piper instalado en imagen y descarga inicial de voz configurada.
- Música procedural original mezclada con narración o vídeo silencioso; fondos IA reutilizados en escenas.
- 14 pruebas locales superadas. Docker, descargas de modelos y redes reales no verificados. ComfyUI, Postiz, analítica y validación de producción pendientes.

## 0.12.0
- Reparado compose.yaml: claves duplicadas y dependencia del scheduler mal indentada en 0.11.0.
- Nuevo resumen orientado a tareas, navegación de cuenta accesible en móvil y tablet, foco visible y movimiento reducido.
- 14 pruebas de aplicación superadas. Compose validado estructuralmente con YAML estricto; Docker no disponible en el entorno de pruebas.
- No es una versión definitiva: ComfyUI y Postiz externos, analítica social y validación de producción pendientes. Diseño no comprobado en navegador real.

## 0.13.0
Configuración inicial segura y panel de disponibilidad de servicios. 14 pruebas locales superadas. Pendientes: despliegue Docker real, ComfyUI/Postiz autoinstalables, analítica social y validación de publicación. No es una versión definitiva.

## v0.14.0
Editor de imágenes 4:5 y carruseles de cinco diapositivas, persistencia independiente por diapositiva y exportación JPEG. Se conservan stories y reels. 15 pruebas locales superadas. Pendientes: API Meta directa, publicación de carruseles, proveedores GPU bajo demanda, presupuesto automático, editor libre de capas y validación visual y Docker. No es una release de producción.

## 0.15.0 — entrega incremental
- Envío de carruseles a Postiz con todos los JPEG ordenados; prueba de contrato local simulada, no publicación real.
- Aprobación y programación desde el editor de imágenes y carruseles.
- Instalador de Compose (requiere Docker previamente instalado).
- No es una certificación comercial: siguen pendientes Meta directo, editor libre, presupuesto, analítica, infraestructura externa y validación real.

## 0.16.0
Instagram Login directo: cola persistente, URLs firmadas, imagen/carrusel/story/reel, protección frente a reenvío ambiguo. Pruebas simuladas, no publicación real. Pendientes: OAuth interactivo y renovación, analítica, editor por capas, presupuesto, despliegue integral y validación comercial.

## 0.17.0
Cifrado de credenciales por marca, panel de operaciones, métricas básicas Instagram bajo demanda, reservas presupuestarias transaccionales y programación automática opt-in de nuevos reels/stories semanales. Pendientes: conectar reservas a proveedores de pago, editor libre, facturación, renovación de tokens, instalación ComfyUI/Postiz, pruebas reales de Docker y Meta, auditoría de seguridad y UX. No es una certificación comercial.

## 0.18.0
Perfil de producción Caddy HTTPS, script de despliegue desde production y copia consistente con parada de escritores. No implica certificación comercial ni validación real de Docker. Se mantiene la funcionalidad de 0.17.0 y sus limitaciones.

## 0.19.0
Administración de cuentas: suspensión/reactivación, asignación adicional de marcas, restablecimiento administrativo, cambio de contraseña personal, revocación global de sesiones y auditoría básica. Limitación de intentos por correo (cinco intentos, quince minutos; no es protección distribuida completa). Nuevas tablas creadas al iniciar. Pendientes: invitaciones por correo, recuperación autónoma, MFA, permisos granulares y auditoría de seguridad integral.

## v0.20.0 — Canvas Studio
Editor de capas para imágenes y diapositivas: texto, rectángulos, recursos de marca, arrastre, orden, propiedades, tres plantillas y deshacer local. Documento persistente y exportación JPEG en servidor. La vista previa del navegador puede diferir en tipografía del render Pillow. No incluye edición generativa por regiones, timeline de vídeo ni generación automática de plantillas por IA. Las integraciones externas siguen sujetas a validación.

## v0.21.0 — Dirección artística editable
Tres composiciones de marca generadas en servidor, con textos, colores y fotografía existente en capas independientes. Acceso desde Canvas Studio, solo borradores sin publicaciones. No utiliza un modelo generativo de imágenes. Sustituye el diseño guardado de la diapositiva. Pruebas: 22. Sin cambios de esquema ni dependencias. Docker y navegador real no verificados.
