# Reestructuración integral · auditoría y progreso

Documento vivo para continuar entre sesiones. Empieza: 14-12-2026. Rama de trabajo: `develop`.
Leyenda: **Hecho y probado** · **Hecho, falta prueba real** · **Pendiente** · **Bloqueado (externo)**.
Las cifras marcadas como *medido* proceden de ejecuciones reales; *estimado* indica que no se ha ejecutado.

## 1. Estado de Git y despliegue (auditado el 14-12-2026)

| Rama | Último commit | Relación |
|---|---|---|
| `origin/develop` | 0dc0551 (14-12 21:52) antes de esta sesión | 0 por detrás de main; main solo añade commits de merge |
| `origin/main` | 4438aa5 «Merge pull request #18» (14-12 21:53) | 165 commits por delante de `production` |
| `origin/production` | e00668c (13-12 15:48) | sin commits propios |

- El repositorio **no declara** qué rama despliega Coolify. `docs/CONTABO-RELEASE.md:4-18` establece: `main` = preproducción (proyecto Coolify y volúmenes propios), `production` = studio.eveliax.com, promoción del mismo SHA tras aceptación. Solo la interfaz de Coolify puede confirmarlo.
- No existe ningún endpoint que exponga el commit desplegado (no hay `/health` ni `/version` públicos). Hasta añadirlo, «producción actualizada» no se puede verificar desde fuera.
- La copia local de `develop` la comparten otros procesos (stash/pull automáticos). Trabajar con commits pequeños e inmediatos.

## 2. Hallazgos de la auditoría

### 2.1 Regresión: variedad de propuestas (causa real)
- `auto_proposal_plan` (`src/AutoProposals.php`) convierte **todas** las piezas fijas automáticas en un prompt de imagen neuronal y `ProposalComposition` superpone el titular (6 maquetas: photo, upper, lower, paper, poster, label). Nunca llamó al director de arte (`cd_proposals`). Las composiciones vectoriales, tipográficas, de datos y con fotos del cliente solo existían en las entradas manuales (`graphic-create.php`, `creative-packs.php`, `starter-adapt.php`).
- La galería las ocultó después: 60ec8ff (10-12) convirtió los diseños sin capa de imagen en «plantillas» (`?templates=1`); e680787 (10-12) relegó el catálogo vectorial de inicio a respaldo; cbae35d (14-12) movió los reels tipográficos a conceptos.
- c4127e4 (14-12) hace que, si hay ruta neuronal, se salte el stock; la biblioteca del cliente casi nunca se elige porque exige ≥2 palabras en común con el título y el prompt en inglés (`src/Campaigns.php:50-58`) y excluye archivos usados en las últimas 120 piezas. *Probable, no medido con datos reales.*
- La admisión del catálogo compartido rechaza todo lo que no sea generación neuronal original: correcto para el catálogo, no afecta a las propuestas privadas.

### 2.2 Página de propuestas
- El bloque «Catálogo creativo · administración» ejecutaba `auto_catalogue_bootstrap/refresh`: encola 4 lotes neuronales (uno por canal) en el espacio interno del catálogo, nunca en una marca cliente; tras la admisión, los resultados pasan a `shared_proposal_media` y los ven todos los clientes como inspiración. Es una operación de plataforma situada en una página creativa.
- Cabecera con cuatro botones (dos duplicados en la barra de la galería), «Guía de configuración» en una zona creativa, párrafos explicativos permanentes, lista de encargos en tarjetas grandes y ocho filtros visibles antes de la primera previsualización.
- **Error real**: `assistant_gallery_page_count()` llamaba a `max(0, ...[])` → `TypeError` → **HTTP 500 en `proposals.php` para cualquier espacio sin propuestas** (reproducido en develop intacto mediante `tests/http/customer_workspace.php`).

### 2.3 Pruebas en rojo heredadas (develop 0dc0551, sin cambios de esta sesión)
| Prueba | Causa | Acción |
|---|---|---|
| `open_image_routes.php` | ruta `sdxl-feed` añadida en 66f5023 sin actualizar la prueba | prueba alineada |
| `platform_navigation.php` | (introducido y corregido en esta sesión) | — |
| `customer_workspace.php` | HTTP 500 anterior + «Mis contenidos» ocultaba publicaciones `scheduled` desde 669917c; contenido propio sin idioma observado oculto; etiqueta «pendiente» invisible en plantillas | **Corregido en el código** (d54278e): estados propios en `WORKSPACE_OWN_PUBLICATION_STATUSES`, filtro Estado, fecha programada y enlace al calendario. PASS 37 |
| `graphic_flow.php` | el autofix encogía texto superpuesto hasta hacerlo ilegible | **Corregido en el código** (e003371): si no cabe texto legible, el bloque se desplaza bajo el que se superpone. PASS 43 |
| `model_center.php` | textos de estado renombrados a propósito (`SIN CONFIGURAR`, «Falta STUDIO_SPEECH_URL…», «Sin endpoint registrado») | prueba alineada con las etiquetas actuales; sigue exigiendo que nunca aparezca como activo (51d925b). PASS 68 |
| `publication_video.php` | 9e77f44 cambió el tipo de excepción a `InvalidArgumentException` para mostrar el motivo en el editor | aislamiento e inmutabilidad intactos; prueba con el tipo correcto (51d925b) |

## 3. Cambios de esta sesión

| Commit | Qué | Estado |
|---|---|---|
| 395225e | Catálogo global trasladado a `catalogue-admin.php` (Superadministración › Plataforma › Catálogo global) con los mismos servicios; `auto_catalogue_retry_admission()`; cabecera compacta, vistas (Propuestas, Guardados, Republicaciones, Colecciones), estados de encargos en una línea, lote automático plegado, búsqueda por texto | Hecho y probado (HTTP + navegador) |
| 2a203ca | Corrección del HTTP 500 con galería vacía; pruebas obsoletas alineadas; `tests/http/catalogue_admin.php` (24 comprobaciones: roles, CSRF, espacio interno, idempotencia) | Hecho y probado |
| fb777dd | **Piezas automáticas con diseño propio**: ~1 de cada 3 piezas fijas de un lote `auto` (mínimo una) la construye el director de arte (retícula suiza, cartel tipográfico, datos, pizarra, geometría…) o la compone con **fotos subidas por el cliente** (collage, bloque partido), alternando. Excluye logotipos, resultados IA, stock y copias de inicio; respeta las fuentes creativas de la marca. Documento por capas editable que supera `design_quality`; si ningún concepto la supera, la pieza sigue siendo neuronal. Modo neuronal y catálogo compartido sin cambios. Idempotente ante reintentos. Visible en la galería y en el feed | Hecho y probado (`tests/integration/auto_design_slots.php`, 22 comprobaciones con renderizado real) |
| 5d33d66 | Filtros secundarios en «Más filtros»; vistas en una línea en móvil; sin acción duplicada; `tests/browser/proposals-layout.cjs` (1440 px y 390 px, sin errores de consola ni desbordamiento) | Hecho y probado (Chromium real) |

| 054532b | Merge de la PR #20 (cuotas gratuitas por proveedor, proveedor OpenAI opcional) | Hecho y probado |
| 1838b73 | **Identidad del despliegue**: `public/version.php` (commit, rama, fecha de build, origen; sin secretos, `no-store`), sellada en la imagen desde `SOURCE_COMMIT`/`COOLIFY_BRANCH`; visible en Superadministración. Procedimiento en `docs/CONTABO-RELEASE.md` | Hecho y probado (`tests/build_info.php`, `catalogue_admin.php`) |
| 42ed7ea | **Selección múltiple** en propuestas: guardar, crear borradores (mismo servicio que la tarjeta; nunca aprueba ni publica), descartar y restaurar (`proposal_dismissals`). Filtro Estado (disponibles, guardadas, con borrador, descartadas). Colecciones de la PR #19 (Todas, Mis marcas, Genéricas, Ideas y plantillas) y botón «Generar propuestas» visible. La vista `?catalogue=1` de la PR #19 no se integra: duplica `catalogue-admin.php` | Hecho y probado (`tests/http/proposal_bulk.php`, 21) |
| c4c3c61 | Panel de aeropuerto: filas a la altura de su texto, centradas; sin cajas vacías gigantes | Hecho y probado (render real revisado; `creative_packs`, `creative_director`) |

| 8b7061a | Diseños vectoriales terminados (sin hueco pendiente, sin errores, puntuación ≥ 70) visibles como propuestas, no solo en «Ideas y plantillas» | Hecho y probado (`proposal_bulk`) |
| 049f88b, 471a4b4 | **Redes sociales (cliente)**: estado claro por red y marca, una acción principal, «Comprobar conexión» con sonda de identidad de solo lectura (limitada a 1/min, auditada), desconexión explicada; la configuración OAuth de la plataforma solo para superadministración | Hecho y probado (`tests/http/social_connections_page.php`, navegador 1440/390 px) |
| a232414 | Director de arte: la sintaxis «valor \| detalle» ya no llega al lienzo; pizarra blanca y pizarra verde muestran los puntos como lista; tipografía de marca en colecciones. Peor puntuación revisada (23 conceptos × 4 formatos × 4 kits): **58 → 86/100** | Hecho y probado (hoja de contactos renderizada y revisada) |
| 77ba82a | `main` = árbol idéntico a `develop` (d453135) | Publicado; despliegue **no verificable** (ver 4b) |

Revisión visual de los diseños automáticos renderizados (servidor, mismo renderizador que la exportación): conceptos distintos, tipografía de marca, cuerpo de texto real y fotos del cliente en collage.

## 4. Pendiente por fase (orden de ataque)

**Fase 2 · Estabilidad**
1. Revisar estados «completado» sin archivo en propuestas, biblioteca, calendario y LinkedIn (exigencia del encargo §19).

**Fase 3 · Reestructuración**
2. Mostrar por defecto los diseños manuales con vista previa y sin errores de calidad (hoy siguen en «Ideas y plantillas»).

**Fase 4 · Producción neuronal (requiere decisión económica)**
6. Vídeo: los endpoints RunPod de vídeo (Wan 2.2) y voz excluyen 3090/L4/A5000 y no obtuvieron worker en 15 min el 10-12 (*medido*). Música ACE-Step 30 s ≈ 0,06 $ y SFX MOSS 10 s ≈ 0,08 $ por trabajo (*medido*). La autorización de 1,00 $ del 10-12 caduca el 17-12 y solo cubre 8 trabajos concretos: no se ha usado ni ampliado.
7. Avatares (LivePortrait, MuseTalk, LatentSync, Hallo, EchoMimic): sin evaluar en esta sesión; requieren GPU y verificación de licencias individual.

**Fase 5-6**: agentes, plantillas, QA transversal, similitud perceptual, router de proveedores: ver encargo; sin cambios en esta sesión.

## 4b. Estado real de los motores (medido 14-12, 23:00–23:30)

| Motor | Estado | Evidencia |
|---|---|---|
| Cloudflare FLUX.2 Klein 4B | **Verificado** | `bin/model-acceptance.php --run=cloudflare-klein` PASS; foto editorial 1024² en 3,0 s revisada visualmente (manos de ceramista, luz natural, sin artefactos) |
| Cloudflare FLUX.1 Schnell | **Verificado** | PASS; 3,2 s. Calidad inferior: añade texto ilegible en superficies. Klein queda como opción preferente para fotografía |
| Groq (gpt-oss-20b/120b, qwen3.8-27b, whisper-large-v3-turbo) | **Clave válida; modelos bloqueados a propósito** | `GET /models` 200. En `ai_models` constan con coste y uso comercial «unknown» y `enabled=0`: el router exige clasificar coste (plan gratuito sin tarjeta) antes de habilitarlos |
| RunPod (vídeo, voz, música, SFX) | **Bloqueado solo en la instancia local (WSL)** | Corrección del 15-12: el diagnóstico se hizo con `config.php` local y la base de datos local `studio@127.0.0.1:3309`. Su credencial de panel (guardada el 10-12, termina en …rb3d) descifra bien, pero RunPod responde igual que ante una clave inventada (`401`): es una **copia local obsoleta**, no la clave vigente de Contabo, que funciona. Diagnóstico centralizado: Superadministración › Servicios › «Diagnosticar RunPod» o `php bin/credential-diagnose.php` (fuente efectiva, prioridad panel > variable, descifrado, clave no reconocida / sin permisos / endpoint de otra cuenta / red; huella comparable entre instancias). Autorizaciones restantes: #1 0,11 $ de 0,70 $; #2 0,16 $ de 0,30 $; sin cambios |
| Speech (Piper + Whisper), ZipVoice, Ollama | **Sin configurar en local** | Viven en Contabo; sin túnel ni URL en esta máquina |
| Coolify / producción | **No servido** | `studio.eveliax.com` → certificado por defecto de Traefik y HTTP 503. SSH con la clave de despliegue requiere frase/agente; no hay token de API de Coolify |

## 5. Decisiones pendientes de dirección
- Lista de GPU permitidas en los endpoints RunPod de vídeo y voz (hoy sin capacidad disponible) y nuevo presupuesto de validación.
- Confirmar en Coolify qué rama sirve studio.eveliax.com. *Medido 14-12 22:40*: `https://studio.eveliax.com` responde con el certificado por defecto de Traefik (autofirmado) y `http://` devuelve **503**: el dominio no está enrutado a ningún contenedor sano en este momento. Tras desplegar, `curl https://studio.eveliax.com/version.php` debe devolver el commit esperado.
- Promoción de `main` a `production` (165 commits pendientes).

## 6. Avance del 15-12 (tarde)

| Bloque | Cambio | Evidencia |
|---|---|---|
| Presupuestos | Presupuestos mensuales en `spend.php`: una aprobación abre cada mes natural una autorización con importe mensual y máximo por generación (vigencia ≤ 12 meses). Pausa/finalización revocan la del mes; subida de tarifa o parada de emergencia impiden la renovación y lo explican. No se ha creado ningún presupuesto ni ampliado ningún límite. | `tests/integration/spend_budgets.php` (34), `tests/http/spend.php` (35) |
| Integridad | `dc23094` dejó `src/CostEngine.php` sin poder interpretarse (sustitución con `$` en una expresión regular) y había llegado a `main`. Reparado y la alerta de autorización agotada restaurada. | `cost_engine` (34), `spend_guard` (91) |
| GPU | Transporte `gpu_gateway`: las mismas imágenes de los workers sirven por HTTPS desde Modal, Beam o un servidor GPU propio (`gpu-workers/gateway`), con token, cola acotada y corte duro por tiempo máximo. Comprobaciones de disponibilidad por proveedor. | `gpu-workers/gateway/test_gateway.py` (15), `tests/integration/gpu_gateway.php` (23; handler de CPU, **sin inferencia neuronal**) |
| Ramas GPU | `gpu-voice/video/music/sfx` no tienen commits propios. Se conservan hasta comprobar que ningún endpoint de RunPod compila desde ellas (lista en `gpu-workers/RELEASES.md`). | `git rev-list` |
| Despliegue | `php bin/health.php --public=URL --expect=SHA` y `deployment/contabo/diagnose.sh` (solo lectura). Medido: `studio-dev` responde sin `/version.php` (versión anterior al 15-12); `studio.eveliax.com` presenta el certificado por defecto de Traefik y no hay ningún router sano. | `tests/release_health.php` |
| Trivial | Geografía (Banco Mundial), ciencia (PubChem), arte e historia; «contrastada» exige el nombre completo; deduplicación semántica; rotación a partir de 5 000 preguntas activas por idioma. | `tests/integration/trivia.php` (49); descubrimiento real en ca/es/en/fr revisado |
| Groq | El acuerdo de servicios (22-06-2026) permite integrar la API en una aplicación propia sin distinción de plan y no usa las entradas para entrenar; el plan gratuito no tiene límite de gasto configurable. Se activará cuando se confirme que la cuenta no tiene método de pago. | console.groq.com/docs/legal/services-agreement |
