# Auditoría y entrega · 6 de diciembre de 2026

## 1. Estado inicial verificado

Partí del paquete `creative-studio-handoff.zip` (113 archivos, unos 190 KB de código PHP y JS). No tuve acceso al repositorio `evemf/creative-studio` desde este entorno, así que este trabajo se hizo sobre el paquete y hay que integrarlo en `develop` (ver apartado 6).

| Comprobación | Resultado |
|---|---|
| Sintaxis PHP (todos los archivos) y JS (`node --check`) | Correcta |
| 24 scripts de `tests/` | Pasan, pero son **unitarios**: ninguno toca la base de datos ni HTTP |
| Esquema en MariaDB 10.11 real (instalación limpia) | Se aplica sin errores (22 tablas) |
| Login y 14 pantallas por HTTP (`php -S`) | Responden 200 sin avisos PHP |

### Hallazgos (antes de los cambios)

**Seguridad y multiempresa**
- No existían roles, superadministración ni registro de auditoría. Todos los usuarios de un cliente tenían los mismos permisos y nadie podía administrar la plataforma desde la aplicación.
- El límite de intentos de login se guardaba en la sesión: bastaba con descartar la cookie para probar contraseñas sin límite.
- No había forma de desactivar un usuario sin borrarlo.
- La consulta del usuario estaba copiada en las 24 pantallas, con tres variantes distintas. Cualquier cambio de autorización obligaba a tocar 24 archivos.
- `jobs` no tenía índice por cliente; `creative_projects` usa `BIGINT UNSIGNED` y el resto `BIGINT` (no rompe nada porque no hay FK, pero impide añadirlas).

**Control económico e IA**
- El único control era un contador mensual de **llamadas** por cliente. No había importes, presupuesto, autorización previa, conciliación del coste real ni avisos.
- «Gratuito» era una casilla en `config.php` sin catálogo, sin cuota diaria y sin distinguir clases de coste.
- El router no tenía caché, circuit breaker ni trazas: los errores se descartaban en silencio y la campaña fallaba con un mensaje genérico.

**Operación**
- Las migraciones no estaban versionadas: `migrate.php` volvía a ejecutar `schema.sql`, así que una columna nueva en una tabla existente no se aplicaba nunca.

**Funcionalidad (sin cambios en esta entrega; ver apartado 5)**
- Voz: solo se guardan muestras. No hay síntesis ni clonación.
- Imagen: el agente creativo devuelve *prompts*. No hay motor de inferencia.
- Montaje de vídeo: el montaje y la exportación ocurren en el navegador. El agente `media` solo prepara escenas.
- La campaña es una secuencia rígida de 9 etapas, sin grafo de dependencias, paralelismo ni delegación.
- Investigación: hace búsquedas en Wikipedia sin verificar nada (esto ya está bien señalado en la interfaz).

## 2. Cambios implementados

### Migraciones versionadas
- `src/Migrations.php` y la carpeta `migrations/`: tabla `schema_migrations`, bloqueo `GET_LOCK` contra ejecuciones simultáneas y pasos idempotentes, portables entre MySQL 5.7/8 y MariaDB (no usan `ADD COLUMN IF NOT EXISTS`).
- `bin/install.php` se niega a ejecutarse sobre una base con usuarios. El primer usuario se crea como superadministrador.

### Plataforma: roles, superadministración y auditoría (`src/Auth.php`)
- Nuevas columnas `users.role` (owner/admin/editor/viewer), `platform_admin` y `active`. Los clientes tienen motivo de suspensión y límites de almacenamiento y tareas.
- `auth_context()` centraliza la autenticación. Las 24 pantallas usan ahora el mismo punto de autorización (sustitución mecánica verificada pantalla a pantalla).
- **Contexto de cliente autorizado, visible y auditado**: la superadministradora pulsa «Entrar como soporte», queda registrado `admin.enter_tenant` y se muestra un aviso fijo en todas las páginas HTML hasta que sale.
- Bloqueo de login persistente en base de datos, por email (5 fallos) y por IP (20 fallos), con espera creciente de hasta 1 hora. Además: tiempo constante ante usuarios inexistentes y rehash de contraseñas.
- `audit_log` registra logins, alta y suspensión de clientes, cambios de usuarios, límites, catálogo, accesos a modelos y decisiones de coste.

### Cost Engine (`src/CostEngine.php`)
- Cinco clases de coste: `self_hosted`, `free_quota`, `paid`, `infra` y `unknown`.
- Importes en micro-unidades enteras, sin errores de redondeo.
- Presupuesto mensual por cliente y presupuesto global de plataforma. **La reserva es transaccional** (`SELECT … FOR UPDATE`, siempre en el mismo orden de bloqueo) antes de cualquier llamada. Después se concilia con el uso real que devuelve el proveedor, o con la estimación si no lo devuelve.
- Las llamadas gratuitas consumen la cuota diaria registrada para el modelo, también de forma atómica.
- Coste desconocido, o modelo de pago sin precios → **no se ejecuta** y se avisa al cliente y a la plataforma.
- Cuatro políticas de pago por cliente: bloquear (por defecto), aprobación del cliente, aprobación de la plataforma, o automático dentro del presupuesto con umbral opcional de autoaprobación.
- Las autorizaciones se piden con el coste estimado, sin duplicados y de un solo uso. Al aprobar, la campaña o el encargo vuelve a la cola; al rechazar, se detiene.
- Avisos: umbral de presupuesto, presupuesto agotado, coste desconocido, sobrecoste frente a la estimación y autorización solicitada.
- Las reservas que deja un proceso caído se liberan solas desde el cron (`bin/worker.php`).

### Intelligence Engine (`src/IntelligenceEngine.php`)
- Catálogo de modelos en base de datos (`ai_models`) con licencia, uso comercial, política de datos, idiomas, etapas, calidad, prioridad y fecha de verificación. **Las claves siguen solo en `config.php`** (`provider_keys`).
- Selección por tarea: primero lo gratuito y autoalojado, después idioma, calidad y prioridad. Excluye modelos sin clave, de otra etapa, prohibidos para ese cliente o con el circuito abierto.
- Fallback entre proveedores, un reintento ante 429/5xx, y circuit breaker (3 fallos seguidos → 5 minutos fuera).
- Caché persistente por cliente (30 días): una petición idéntica no vuelve a llamar al proveedor.
- Trazas en `ai_calls`: modelo, estado, latencia, tokens, coste, uso de caché y tipo de error.
- Proveedores añadidos: Google AI Studio, Mistral, Cerebras, Cloudflare Workers AI y Ollama/vLLM autoalojado. Este último usa una URL fijada por la operadora, nunca por el cliente.
- Integrado en el worker de campañas, en los encargos de la oficina y en el asistente rápido. `intelligence_run()` conserva su firma, así que el resto del código no cambia.
- Las campañas y encargos tienen un estado nuevo, «Pendiente de autorización de coste». El mensaje de error dice la causa concreta (cuota agotada, IA desactivada, sin proveedores…) sin exponer claves.

### Pantallas
- `public/admin.php` (solo superadministración): clientes (alta con contraseña inicial de un solo uso, suspensión, límites y política de pago), usuarios (rol y activación), presupuesto global, catálogo de modelos con estadísticas de 30 días y reinicio del circuito, permisos de modelo por cliente, autorizaciones pendientes de todos los clientes, avisos y registro de auditoría.
- `public/consumo.php` (cada cliente): presupuesto, gasto, reservas y saldo disponible; política vigente; recursos gratuitos disponibles con su cuota diaria; autorizaciones pendientes con coste estimado (solo roles owner/admin pueden decidir); avisos; historial de generaciones.
- Nueva entrada «Consumo y costes» en la navegación.

## 3. Verificación realizada

| Prueba | Resultado |
|---|---|
| 24 pruebas unitarias existentes | Pasan |
| `tests/integration/cost_engine.php` (MariaDB real) | 29 comprobaciones correctas, incluida una **carrera de 12 procesos** contra un presupuesto que admite exactamente 5 reservas: pasan 5, ni una más |
| `tests/integration/intelligence_engine.php` | 15 comprobaciones: orden de candidatos, reintento y fallback, caché, circuit breaker, salida inválida rechazada, autorización y conciliación del coste real, restricción por cliente, compatibilidad de `intelligence_run` |
| `tests/integration/auth.php` | 12 comprobaciones: aislamiento entre clientes, contexto auditado, usuario desactivado, cliente suspendido, bloqueo de login |
| HTTP de extremo a extremo con `php -S` | Instalación limpia; login; 14 pantallas sin errores; alta de cliente; entrada auditada con aviso en las 14 pantallas; marca creada en el cliente correcto; `admin.php` devuelve 403 al cliente; el cliente no ve ni puede aprobar autorizaciones de otro; la aprobación reactiva la campaña; el 6.º intento fallido devuelve 429 aunque cada intento use una sesión nueva |
| `bin/worker.php` real con un catálogo solo de pago | La campaña queda «pendiente de autorización» sin enviar ninguna petición HTTP |
| Migraciones dos veces seguidas | La segunda no aplica nada |

**No verificado**: llamadas reales a proveedores (aquí no hay claves y la red está restringida), MySQL de CDMON (versión y límites), navegador real (solo HTML por HTTP) y concurrencia del cron en CDMON.

## 4. Proveedores gratuitos: datos comprobados el 6/12/2026

Están en el catálogo como sugerencias **deshabilitadas** (migración 004). Comprueba las condiciones en la consola de cada proveedor antes de habilitarlas.
- **Groq**: plan Free sin cargo mientras la cuenta no tenga método de pago. Límites por organización y por modelo (referencia publicada para `gpt-oss-120b`: 30 RPM, 1.000 peticiones/día, 200K tokens/día).
- **OpenRouter** (`:free` y `openrouter/free`): 20/min y 50/día **por cuenta**, 1.000/día tras comprar 10 créditos. Los intentos fallidos cuentan y un saldo negativo bloquea los gratuitos. Los proveedores de modelos gratuitos pueden registrar prompts.
- **Cloudflare Workers AI**: 10.000 neuronas/día gratis. Algunos modelos exigen el plan Workers Paid.
- **Google AI Studio (Gemini)**: tiene nivel gratuito, pero las condiciones de uso de datos del nivel gratuito difieren de las de pago. **No lo uses con datos de clientes** sin revisar los términos vigentes.

## 5. Pendiente (alcance del encargo no cubierto en esta entrega)

Por orden de prioridad propuesto:
1. **Voice Studio** (prioritario según el encargo): síntesis y clonación con consentimiento verificable. Requiere un motor en infraestructura bajo demanda (GPU); el contrato de coste `infra` ya está preparado en el Cost Engine. Hay que elegir motor revisando su licencia comercial, porque algunos modelos de clonación populares la prohíben.
2. **Orquestador con grafo de dependencias**: sustituir la cadena fija de 9 etapas por tareas con dependencias, ejecución paralela, delegación entre instancias y regeneración parcial. Las colas, los bloqueos y el estado `authorization` ya existen como base.
3. **Image Studio con inferencia real** (ComfyUI/FLUX/SDXL en GPU bajo demanda; rembg y Real-ESRGAN pueden ir en CPU).
4. **Brand DNA con indexación y recuperación** (fragmentos y búsqueda por marca) para no enviar toda la biblioteca a los modelos.
5. Aplicar los límites de almacenamiento y tareas por cliente que ya se guardan, permisos finos por rol en cada acción (hoy el rol solo se aplica a las decisiones de coste y a la superadministración), y una vista solo de lectura para `viewer`.
6. Reconciliación de facturación con las APIs de uso de cada proveedor y avisos por email (hoy los avisos solo se muestran en la aplicación).

**El documento del encargo llegó cortado** en la sección 12 («Debe poder construir…»). Faltan los requisitos completos de Voice Studio y todo lo que venga después.

## 6. Cómo integrarlo

1. Copia de seguridad de la base de datos y de los archivos. Conserva `config.php` y `private-*`.
2. Copia el contenido del paquete sobre una rama desde `develop`.
3. `php bin/migrate.php`: aplica las migraciones 001-004. El primer usuario existente pasa a ser superadministrador.
4. Añade a `config.php` las claves nuevas (ver `config.example.php`) y entra en `admin.php` para clasificar el catálogo y fijar presupuestos.
5. Pruebas de integración contra una base **desechable** cuyo nombre contenga `test`:
   `STUDIO_TEST_DSN='mysql:host=localhost;dbname=studio_test;charset=utf8mb4' STUDIO_TEST_USER=… STUDIO_TEST_PASS=… php tests/integration/cost_engine.php` (y `intelligence_engine.php`, `auth.php`).
6. No se ha desplegado nada en producción.

---

## 7. Segunda entrega: panel de Servicios y Voice Studio

### Decisiones (elegidas por ser la opción más segura y barata)
- **GPU: RunPod Serverless en región europea.** Cobra por segundo, se apaga sola cuando no hay trabajo y se abre la cuenta con tarjeta propia. Las plataformas chinas exigen móvil chino y registro con identidad real. Registrar la cuenta a nombre de otra persona la haría responsable legal de ella, y enviar voces de clientes a China plantea problemas de RGPD. Vast.ai queda como alternativa barata para trabajos sin datos personales (no está conectada todavía).
- **Motores de voz abiertos con licencia comercial:** Kokoro (Apache-2.0) para voces predefinidas y Chatterbox Multilingual (MIT, con marca de agua en cada audio) para clonar voces autorizadas.

### Implementado
- **Panel «Servicios»** en `admin.php`: cada servicio muestra su etiqueta de coste (Gratis / Gratis con límite / Pago por uso / Suscripción) y su estado. Las claves pegadas se cifran con libsodium usando `oauth_encryption_key` y nunca se vuelven a mostrar. Los endpoints de GPU se dan de alta con su precio por hora y tienen un botón «Probar conexión».
- **Conector RunPod** (`src/Gpu.php`): envío asíncrono y consulta de estado; cancelación tras 20 minutos; estimación del coste incluyendo el arranque en frío; conciliación con los segundos reales que factura RunPod (`executionTime` + `delayTime`), también cuando el trabajo falla.
- **Voice Studio** (`src/Voice.php`, `public/voice.php`):
  - Muestras subidas o grabadas con el micrófono.
  - **Perfiles de voz clonada con consentimiento registrado**: titular, texto aceptado, usuario, IP y fecha, todo auditado. La revocación es inmediata y cancela los encargos pendientes.
  - Narraciones de hasta 5.000 caracteres en 6 idiomas, con control de velocidad.
  - Coste estimado y autorización previa según la política del cliente.
  - Los encargos siguen procesándose aunque se cierre el navegador.
  - Descarga en MP3, reintento y cancelación.
  - Permisos por rol: viewer solo escucha, editor genera, admin gestiona voces y consentimientos.
- **Worker de GPU** (`gpu-workers/voice`): Dockerfile, handler de RunPod, pesos de los modelos incluidos en la imagen y guía de puesta en marcha paso a paso.
- `bin/worker.php` avanza también los trabajos de voz, y cada paso queda aislado para que un fallo no bloquee los demás.

### Verificado
- `tests/integration/voice.php`: 26 comprobaciones contra MariaDB con RunPod simulado. Cubren cifrado de claves, bloqueo por defecto sin llamada remota, autorización y reactivación, facturación por segundos reales, consentimiento obligatorio, aislamiento entre clientes, revocación, fallo de GPU facturado y explicado, reintento, clave errónea sin reservas huérfanas y validaciones.
- HTTP: alta de clave y endpoint en Servicios, Voice Studio sin errores, encargo creado y procesado desde la página.
- Worker Python: validaciones y troceo del texto (`test_local.py`).
- **Sin verificar**: la síntesis real en GPU (no hay GPU ni cuenta de RunPod en este entorno) y la construcción de la imagen Docker.

### Pendiente para nivel comercial
1. Construir la imagen del worker, desplegarla en RunPod y escuchar los primeros audios reales (ajustar las estimaciones de coste con los tiempos medidos).
2. Orquestador con grafo de dependencias (sustituir la cadena fija de 9 etapas).
3. Image Studio con inferencia real (reutilizará el mismo conector de GPU y el panel de Servicios).
4. Indexación de Brand DNA, aplicación de límites de almacenamiento y tareas, y vista de solo lectura completa para viewer.
5. Avisos por email, conector Vast.ai, catalán (no lo soportan estos motores) y pruebas en CDMON antes de abrir a clientes.
6. Revisión legal del texto de consentimiento de voz y de la política de privacidad (RGPD).

---

## 8. Tercera entrega: herramientas para creadores y community managers

### Video Studio (reels, stories en vídeo y vídeos de feed), rehecho
- Se pueden crear vídeos **sin necesidad de una campaña**, en 9:16, 4:5 o 1:1. Los vídeos que vienen de campañas con guion siguen abriéndose como antes.
- **Línea de tiempo** con miniaturas y reordenación arrastrando, reproductor con barra de posición y atajos de teclado (espacio, flechas, Ctrl+S, Ctrl+Z).
- Por escena:
  - texto en tres estilos (subtítulo con fondo, titular grande, etiqueta), con posición, tipografía, tamaño y colores de marca;
  - foto o vídeo de la biblioteca de la marca, con encaje;
  - movimiento (acercar, alejar, desplazar);
  - transiciones de entrada (corte, fundido, deslizar, zoom);
  - duraciones de medio en medio segundo.
- 6 plantillas: gancho y consejos, producto, storytelling, antes y después, evento, y opinión real. Esta última solo deja un hueco para pegar una opinión real: nunca inventa una.
- **Audio que se guarda con el proyecto**: grabar con el micrófono (por ejemplo, tú en catalán), subir un archivo o usar una narración de Voice Studio. Se pueden añadir música y volumen, y un botón ajusta las duraciones a la narración.
- Guardado automático, deshacer y rehacer, aviso si sales con cambios y modo de solo lectura para viewer.
- Exportación a 1080 px de ancho con el audio mezclado, en MP4 cuando el navegador lo permite, y opción de crear el borrador para Instagram.
- Logo de marca opcional y subtítulos SRT troceados en líneas de unos 42 caracteres.

### Design Studio (posts, carruseles, stories y portadas), ampliado
- **Nuevo diseño en un clic**, sin borrador previo: post cuadrado o vertical, carrusel de 5 páginas, story, portada de reel u horizontal.
- 12 plantillas que se adaptan al formato y usan los colores de la marca, y un **kit de carrusel** (portada, 3 páginas numeradas y cierre).
- Texto: 8 tipografías, peso, cursiva, mayúsculas, interlineado, espaciado entre letras, fondo, contorno y sombra. Las cajas crecen solas con el texto.
- Formas con esquinas redondeadas y borde; líneas e insignias.
- **Stickers de story** de enlace, pregunta, encuesta, cuenta atrás, mención, hashtag y ubicación. Son la parte visual: el sticker interactivo real se añade desde la app al publicar.
- Imágenes subidas desde el propio editor (o arrastradas al lienzo) y de la biblioteca de la marca. Filtros con preajustes, encuadre, volteo y esquinas.
- Tiradores en las cuatro esquinas (también con el elemento girado), guías magnéticas, flechas para mover (Mayús multiplica por 10), bloquear y ocultar, ordenar capas y alinear con la página.
- Fondos con degradado, hasta 20 páginas, guardado automático, descarga de una página o de todas, y envío al borrador.

### Kit de marca (Brand DNA)
- Colores, tipografía de titulares y de textos, logo y usuario en redes. Los usan los dos editores.

### Tu voz en catalán
- Los motores de clonación abiertos con licencia comercial no hablan catalán. El modelo catalán de Projecte Aina con licencia Apache trae voces propias pero no clona; su versión con varios acentos es no comercial.
- **Disponible ya:** grabar las narraciones con tu voz y tu acento directamente en Video Studio, gratis.
- **Grabación guiada** en Voice Studio: 30 frases originales en catalán, cada una guardada con su transcripción y repetible. Es el material para entrenar más adelante un modelo con tu voz (objetivo: unos 30 minutos de audio limpio).

### Verificado
- **Pruebas de navegador reales** (Chrome sin interfaz, micrófono simulado), en `tests/browser/`:
  - Video Studio: 14 pasos, incluidos crear, plantilla, editar, recursos, reproducir, subir narración, grabar con el micrófono, ajustar duraciones, guardado automático, recargar y exportar con audio.
  - Design Studio: 16 pasos, incluidos documento antiguo, crear carrusel, kit, editar con doble clic, estilos, mover con flechas, sticker, subir imagen, filtro, redimensionar por la esquina, biblioteca, guardado automático, recargar, descargar 5 páginas y enviar al borrador.
  - Kit de marca y grabación guiada: 7 pasos.
  - Todas las páginas (`all-pages.sh`): ninguna devuelve errores del servidor.
- He comprobado el vídeo exportado: 1080×1350, con pista de audio, transición de fundido y texto con fondo.
- **Fallos encontrados y corregidos gracias a estas pruebas:**
  - el cabezal quedaba más allá del final al acortar el vídeo;
  - los nombres de archivo perdían los acentos;
  - el texto no se veía en pausa al inicio de una escena;
  - la hoja de estilos global estiraba los botones;
  - las tarjetas de formato estaban apiladas y no se podían pulsar;
  - Brand DNA daba un error fatal porque el núcleo no cargaba el kit de marca;
  - faltaba el favicon.
- Siguen pasando las 24 pruebas unitarias y las 82 comprobaciones de integración.

### Limitaciones conocidas
- La exportación de vídeo ocurre en el navegador y en tiempo real: un vídeo de 60 s tarda unos 60 s. Safari y Chrome recientes graban en MP4; otros navegadores en WebM, que el servidor convierte a MP4 si FFmpeg está activado.
- Solo se usan fuentes del sistema, para mantener la política de seguridad estricta y la privacidad. En otro dispositivo, una tipografía puede verse con una fuente equivalente.
- Los stickers interactivos (enlace, encuesta…) no se pueden crear por API: el diseño marca dónde van.
