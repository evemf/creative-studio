# Estado del proyecto · 6 de diciembre de 2026 (entrega «Fase 1: departamento gráfico»)

Este documento sustituye al historial acumulado anterior, que se contradecía entre sí. Leyenda de estados (encargo §4): **Pendiente · En desarrollo · Implementada · Verificada técnicamente · Validada mediante ejecución real · Cerrada**. «Simulado» significa probado con un sustituto local declarado, nunca presentado como real.

## 1. Resumen

Esta entrega se ha dedicado exclusivamente a la Fase 1 (diseño gráfico y generación de imágenes), siguiendo la regla de completar antes de continuar. No se han ampliado otros departamentos.

- **Cerrado** sin dependencias externas: encargo → tres propuestas de dirección de arte realmente diferenciadas → revisión profesional medida en píxeles con corrección automática → edición en Design Studio → exportación en el servidor (JPEG al tamaño exacto) → borrador de Instagram verificado. Funciona para post, story, carrusel, promoción, infografía, contenido formativo, anuncio, cita y producto.
- **Validado mediante ejecución real** (inferencia neuronal en CPU, en este entorno): quitar fondos con IS-Net y ampliar con Real-ESRGAN a través de la plataforma (cola, HTTP, autenticación, biblioteca, procedencia).
- **Implementado y verificado técnicamente, pendiente de credencial**: generación neuronal con Cloudflare Workers AI (FLUX.2 [klein] 4B): generar, generar desde fotos de referencia (consistencia de producto o persona), editar con instrucciones, rellenar una zona y ampliar el encuadre. Bloqueo externo único: una cuenta de Cloudflare (gratuita) y su token. Prueba de aceptación preparada: `php bin/graphic-acceptance.php`.

## 2. Auditoría inicial (ZIP «eveliax-studio-aceptacion-grafica»)

Línea base ejecutada aquí (MariaDB 10.11.14, PHP 8.3.6): `bin/test.sh` **PASS=76 FAIL=0 BLOCKED=1** (espeak no instalado). En navegador, `design-studio.cjs` y `campaign-office.cjs` **fallaban ya en el ZIP recibido** (comprobado ejecutando el ZIP original), aunque el documento anterior declaraba 6/6.

Carencias del departamento gráfico encontradas:
1. Las «tres propuestas» eran las mismas plantillas con otro color (Editorial / Contraste / Geométrica): misma retícula, mismo recurso, sin criterio.
2. Ninguna generación neuronal operativa: solo una cola ComfyUI para hardware propio, sin inferencia probada; nada para quitar fondos, mejorar resolución, editar con instrucciones, rellenar o ampliar encuadre.
3. Tipografías del sistema (Georgia, Arial Black, Brush Script…): el mismo diseño se veía distinto en cada equipo y con calidad tipográfica pobre.
4. Sin revisión de calidad real: el «preflight» del editor no medía el contraste sobre fotografías, ni el ajuste del texto con métricas reales, ni las zonas seguras de Instagram.
5. Exportación solo en el navegador: ningún agente podía producir una pieza terminada sin una persona con el editor abierto.
6. Vista previa de propuestas con un renderizador simplificado distinto del editor.

## 3. Decisiones técnicas (investigadas en diciembre de 2026)

| Necesidad | Elección | Motivo | Alternativas descartadas |
|---|---|---|---|
| Generación, referencia, edición | **Cloudflare Workers AI · FLUX.2 [klein] 4B** (`@cf/black-forest-labs/flux-2-klein-4b`) | Pesos Apache-2.0 (el único FLUX.2 con uso comercial sin restricciones); texto a imagen, edición y hasta 4 imágenes de referencia en un solo modelo; plan Workers Free con 10.000 neuronas/día y **error, no cobro**, al superarlas; ZDR declarado | FLUX.2 [klein] 9B (licencia no comercial); Hugging Face Inference Providers (0,10 $/mes de crédito gratuito, insuficiente); RunPod/Vast (facturan por tiempo de máquina, no acotable por imagen) |
| Generación rápida | FLUX.1 [schnell] en Workers AI (Apache-2.0) | Respaldo de solo texto a imagen, ≈58 neuronas/imagen 1024² | — |
| Quitar fondos | **IS-Net general-use** (ONNX de rembg, MIT; pesos Apache-2.0) | Calidad buena en CPU (≈2,5 s por imagen aquí) | BiRefNet (≈900 MB, lento en CPU gratuita) |
| Mejorar resolución | **Real-ESRGAN realesr-general-x4v3** (BSD-3-Clause) convertido a ONNX **sin PyTorch** | 4,9 MB, rápido en CPU; la conversión propia evita una imagen de 3 GB | RealESRGAN_x4plus (67 MB, lento en CPU) |
| Infraestructura del worker | Docker en **Hugging Face Space «CPU basic» (gratuito)** o equipo propio | 0 €, se duerme sin uso y despierta bajo demanda | GPU de alquiler (bloqueada hasta autorización expresa) |
| Retoque, ampliación clásica, fondos lisos, composición de inpainting/outpainting | **PHP GD en el propio hosting** | Funciona en CDMON sin infraestructura | — |
| Tipografía | 11 familias **SIL OFL** autoalojadas (Inter, Fraunces, Archivo Black, Nunito, Playfair Display, Oswald, Space Mono, Caveat, Space Grotesk, DM Serif Display, Bricolage Grotesque), WOFF2 para el navegador y TTF para el servidor, con catalán (l·l) y SHA-256 de cada archivo | Mismo resultado en editor, vista previa y exportación; compatible con la CSP `'self'` | Google Fonts por CDN (rompe la CSP y la privacidad) |

Coste neuronal estimado con las tarifas publicadas por tesela de 512 px: imagen 4:5 de 1024×1280 con klein 4B ≈ 157 neuronas (6 teselas × 26,05); con referencias, +5,37 por imagen. Con el tope por defecto de 9.000/día caben ≈ 55 imágenes diarias gratuitas.

## 4. Qué se ha construido

| Componente | Archivos | Detalle |
|---|---|---|
| Director de arte | `src/CreativeDirector.php` | 13 conceptos con su porqué (portada editorial, foto y bloque, galería, retícula suiza, cartel tipográfico, oferta con sello, panel de datos, camino en pasos, ficha de aprendizaje, cita, ilustración geométrica, ilustración generada, producto en escena). Elige 3 por afinidad con la pieza, personalidad de la marca (paleta, tipografía, contexto) y recursos disponibles, y obliga a que difieran en recurso visual, estrategia de color y retícula. Paleta derivada de la marca con contraste garantizado (tinta ≥ 4,5:1), escala tipográfica con ajuste real del texto a su caja, zonas seguras, carruseles con portada, una idea por diapositiva y cierre. Variaciones («Otras tres propuestas»). Explicación en castellano de cada decisión |
| Revisión profesional | `src/DesignQuality.php` | Contraste medido sobre los píxeles reales bajo cada texto (incluida la foto, con el peor caso), texto que no cabe, palabra más ancha que la caja, tamaño mínimo legible, zonas seguras de story y márgenes de feed, superposiciones, salida del formato, jerarquía, número de familias, resolución de imagen frente a su tamaño mostrado, imágenes pendientes. Corrección automática: ajusta tamaños, mueve a zona segura, refuerza o añade velo bajo el texto, recolorea para AA, separa textos. Puntuación 0–100 |
| Renderizador de servidor | `src/DesignRender.php` | Mismo modelo de documento y mismas tipografías que el editor; supersampling ×2; texto con interletrado, alineación, fondo, contorno y sombra; imágenes con cover/contain y foco; degradado de velo (`fade`, también añadido al editor) |
| Flujo de encargos | `src/DesignProposals.php`, `public/graphic-create.php`, `graphic-preview.php`, `graphic-status.php` | Encargo → propuestas persistentes → trabajos de imagen enlazados a huecos `slot:` que se rellenan solos al terminar (también en el borrador si ya se eligió) → «Editar», «Adaptar a» otro formato (se recompone, no se estira), «Crear publicación para Instagram» (exporta y muestra la lista de requisitos) |
| Motor de imagen | `src/ImageEngine.php`, `src/ImageOps.php`, migración 024 | Registro de motores con licencia y privacidad; selección por capacidad, calidad, historial de éxito y coste cero; bloqueo sin declaración (caduca a los 90 días), parada de emergencia de SpendGuard, tope diario propio y libro de neuronas; cola persistente con lease de 5 min, recuperación de procesos caídos, reintentos con espera (máx. 3), espera hasta las 00:05 UTC si la cuota gratuita se agota, idempotencia; aislamiento por cliente y marca; procedencia (motor, modelo, licencia, prompt, semilla, origen) en cada imagen |
| Laboratorio de imagen | `public/image-studio.php/.js/.css`, `public/image-job.php` | Las ocho operaciones sobre la biblioteca, con pincel para la máscara, antes/después y motor elegido visible antes de ejecutar |
| Design Studio | `public/design.php`, `public/design.js` | Panel «IA imagen» sobre la capa seleccionada (incluidos los huecos), revisión y corrección del servidor, exportación a la publicación; tipografías cargadas antes de dibujar y exportar |
| Superadministración | `public/image-engines.php` | Activación, credenciales cifradas, declaración y evidencia, consumo del día, prueba real con muestra |
| Worker de imagen | `gpu-workers/image/` | FastAPI, token Bearer de ≥ 32 caracteres comparado en tiempo constante, una petición por CPU (503 si está ocupado), límites de tamaño, descarga con SHA-256, conversión de Real-ESRGAN sin PyTorch, Dockerfile con versiones fijadas, guía de Hugging Face Space |
| Tipografías | `bin/build-fonts.py`, `fonts/`, `public/fonts/` | Construcción reproducible y `--verify` |
| Aceptación real | `bin/graphic-acceptance.php` | Recorre motores y los seis tipos de pieza en la instalación real; falla si no hay generación neuronal |
| Navegación | `public/studio.js` | «Estudio gráfico» y «Laboratorio de imagen» en la barra lateral; «Generar IA» pasa a llamarse «Vídeo IA» (su función real) |

Retirado: `src/GraphicComposer.php` y su prueba (sustituidos por el director de arte), `docs/` (el encargo pide solo tres documentos generales).

## 5. Pruebas ejecutadas (MariaDB 10.11.14, PHP 8.3.6, Python 3.13, Chrome + Playwright)

| Suite | Resultado | Tipo |
|---|---|---|
| `bin/test.sh` completo | **PASS=79 FAIL=0 BLOCKED=1** (espeak, igual que la línea base) | — |
| `tests/creative_director.php` | 298 comprobaciones: 13 conceptos × 4 formatos × 4 paletas de marca sin errores bloqueantes tras la revisión (peor puntuación 93/100); contraste AA en las 16 combinaciones de paleta; diversidad ≥ 60 en los 7 tipos de pieza; determinismo | Verificado |
| `tests/integration/graphic_studio.php` | 106 comprobaciones: bloqueo sin motor ni declaración, caducidad, parada de emergencia, rutas, estimación de neuronas, cola (idempotencia, lease caído, 3 reintentos, cuota agotada → espera, tope local sin llamada), aislamiento entre clientes, retoque/recorte reales con GD, composición de inpainting y outpainting, propuestas, huecos rellenados, elección, exportación 1080×1350, requisitos de Instagram, adaptación a story y carrusel, circuito completo de 6 tipos de pieza | Verificado con MySQL real; **Cloudflare simulado** con transporte local declarado |
| `tests/integration/image_worker_real.php` | 8 comprobaciones: IS-Net y Real-ESRGAN en CPU a través de la plataforma; alfa del sujeto > 110/127 y esquinas < 20; ×4 exacto; procedencia y licencia; token incorrecto rechazado | **Validado mediante ejecución real** |
| `gpu-workers/image/test_local.py` | Autenticación; recorte (alfa sujeto 254, fondo 0, 2,6 s); ×4 con PSNR 15,04 dB frente a 14,46 dB del bicúbico | **Validado mediante ejecución real** |
| `tests/http/graphic_flow.php` | 36 comprobaciones por HTTP real: roles, CSRF, CSP, escape de texto, vistas previas, aislamiento (vista previa, encargo, elección, exportación, trabajos), publicación lista, revisión y corrección en el editor, exportación desde el editor, API de imagen, página de motores solo para superadministración, credencial nunca mostrada, prueba real del motor local, motor bloqueado explica el motivo sin llamar | Verificado |
| Navegador `graphic-studio.cjs` | 20 aserciones, escritorio 1440 px y móvil 390 px: formulario, tres propuestas distintas, miniaturas del carrusel, sin desbordamiento, editor con revisión/corrección/exportación, publicación lista, laboratorio, sin errores de consola | Verificado (Chrome real) |
| Navegador completo | 6 de 7 suites (77 aserciones). `design-studio.cjs` reparada (la prueba no esperaba la navegación al recorrido tras adjuntar). **`campaign-office.cjs` falla igual que en el ZIP recibido** (orquestador/oficina, fuera de la Fase 1) | — |

## 6. Matriz de aceptación por departamento

| Departamento | Exigido (resumen) | Implementado | Pruebas | Resultado real | Estado | Bloqueo externo |
|---|---|---|---|---|---|---|
| **1. Diseño gráfico e imagen** | Dirección de arte, tres propuestas diferenciadas, generación, referencia, edición, consistencia, fondos, retoque, color, resolución, inpainting/outpainting, ilustración, capas, plantillas, variantes, formatos sociales, evaluación y corrección, exportación a Instagram | Todo lo de §4 | §5 | Circuito completo sin motores externos: **aceptado** (5/5 tipos de pieza listos para Instagram en `graphic-acceptance.php`, puntuación 100/100). Fondos y resolución neuronales: **inferencia real**. Generación FLUX.2: código y protocolo verificados con transporte simulado | Circuito sin generación: **Cerrado**. Fondos y resolución neuronales: **Validado mediante ejecución real** (falta desplegar el worker en un Space). Generación, referencia, edición, inpainting y outpainting neuronales: **Verificada técnicamente** | Cuenta Cloudflare gratuita + token; Space de Hugging Face (gratuito) para el worker. Aceptación: `php bin/graphic-acceptance.php --tenant=ID --brand=ID` |
| 2. Marketing y publicidad | Campaña de 30 días con estrategia y calendario | Agentes de estrategia, copy y dirección creativa vía LLM; orquestador; calendario (entregas anteriores) | Integración del orquestador con LLM simulado | Sin LLM real; sin campaña de 30 días | **En desarrollo** | Clave de un LLM gratuito (Groq/OpenRouter) |
| 3. Voz y sonido | Voces naturales, clonación, catalán, mezcla | Grabación, consentimiento, cola RunPod, Sound Studio con mezcla (entregas anteriores) | voice (simulado), navegador | Sin síntesis neuronal real; catalán sin verificar | **En desarrollo** | GPU (RunPod) bloqueada hasta autorización; pesos Piper `ca_ES` |
| 4. Audiovisual | Reel de 30–60 s editable | Video Studio por escenas, montaje FFmpeg de clips existentes | render_run (FFmpeg real), navegador | Sin vídeo neuronal ni lip sync | **En desarrollo** | GPU |
| 5. Social media | Publicar una story real y recuperar su id | OAuth Meta/TikTok/LinkedIn y publicación oficial (entregas anteriores); los borradores del estudio gráfico ya cumplen los requisitos de la API | publisher/instagram (unitarias) | Nunca probado contra una cuenta real | **Implementada** | App de Meta y cuenta de prueba |
| 6. Agencia autónoma | 50 reels semanales | Orquestador persistente; series de contenido | orchestrator, carga | Depende de 2–4 | **Pendiente** | — |
| 7. Comercialización | Planes, facturación, auditoría | Facturación sandbox, SpendGuard, auditoría | billing, spend_guard | Sin pasarela de pago real | **Implementada** (sandbox) | Pasarela de pago y asesoría fiscal |

## 7. Limitaciones conocidas (no ocultas)

- **Generación neuronal sin inferencia real todavía**: no había credenciales de Cloudflare en esta sesión ni acceso a Hugging Face o Docker Hub desde el entorno. El formato de la petición sigue la documentación publicada; la primera ejecución real debe hacerse con «Ejecutar prueba real» y `bin/graphic-acceptance.php`.
- El modelo recibe las imágenes de entrada reducidas a 512 px (límite del proveedor): en edición e inpainting se recupera la nitidez fuera de la zona editada porque solo se compone la parte enmascarada; dentro de ella, el detalle depende del modelo.
- El renderizador del servidor no sintetiza cursiva y aproxima los filtros CSS de imagen (brillo, contraste, saturación, desenfoque). Las propuestas no usan estas propiedades.
- La imagen Docker del worker no se ha construido aquí (Docker Hub bloqueado desde el entorno); el código, las dependencias fijadas y los modelos sí se han ejecutado con Python 3.13.
- Con «Sin imágenes» o sin motores, un encargo de tipo «post» solo dispone de enfoques tipográficos e ilustración vectorial: las tres propuestas difieren en concepto y color, pero dos comparten familia tipográfica.
- Los textos de las propuestas son los del encargo (editables); la reescritura creativa con LLM corresponde a la Fase 2.
- La oficina virtual no refleja todavía los trabajos de imagen.
- Sin pruebas en CDMON. GD con FreeType es necesario en el hosting (comprobar con `php bin/preflight.php`).

## 8. Dependencias y licencias

Producción PHP sin Composer ni npm. Tipografías: SIL OFL 1.1 (`fonts/licenses/`). Worker de imagen (opcional, fuera del hosting): FastAPI/Starlette (MIT/BSD), Uvicorn (BSD), ONNX y ONNX Runtime (Apache-2.0/MIT), NumPy (BSD), Pillow (MIT-CMU), python-multipart (Apache-2.0); modelos IS-Net (Apache-2.0, distribuido por rembg, MIT) y Real-ESRGAN (BSD-3-Clause). Cloudflare Workers AI: términos de Cloudflare y de Black Forest Labs; pesos de FLUX.2 [klein] 4B y FLUX.1 [schnell] Apache-2.0. Worker de voz y demás servicios: sin cambios respecto a la entrega anterior (Kokoro Apache-2.0, Chatterbox MIT, RunPod SDK MIT).

## 9. Voz en catalán (investigación anterior, vigente)

Vía propuesta: Piper `ca_ES` (código MIT; datos FestCat CC BY-SA 3.0 ES) para la síntesis y OpenVoice V2 (MIT) para el timbre de una muestra autorizada. Matxa multiaccent y alVoCat son CC BY-NC (no comerciales). Kokoro y Chatterbox no hablan catalán. No implementado ni verificado: pertenece a la Fase 3.

## 10. Costes de esta entrega

0 €. Ninguna contratación, recarga ni llamada facturable. Todos los motores que podrían cobrar siguen bloqueados hasta tu declaración.

## 11. Siguiente paso

1. Crear la cuenta gratuita de Cloudflare, registrar ID y token, declarar el plan gratuito y pulsar «Ejecutar prueba real».
2. Desplegar `gpu-workers/image` en un Space «CPU basic» y registrarlo.
3. Ejecutar `php bin/graphic-acceptance.php` en la instalación; si pasa, la Fase 1 queda cerrada también en su parte neuronal.
4. Iniciar la Fase 2 (marketing) con el mismo procedimiento.

## Fase 2 — primera entrega: pizarras educativas
Base exacta: eveliax-studio-fase1-grafica.zip. Nuevo circuito `teaching.php` → documento por capas existente → Design Studio. Tres estilos, cuatro proporciones, 2–6 pasos acumulativos, logo de marca y ayuda LLM opcional mediante el router existente. Vista previa conceptual animada en navegador; exportación de imágenes mediante el editor existente. No es todavía un render de vídeo animado. No se ha añadido publicación automática de secuencias ni plantillas persistentes nuevas. La Fase 2 de marketing de la matriz anterior permanece abierta.
Pruebas de esta sesión: teaching_board.php (12 combinaciones, geometría, progresión, entrada inválida), sintaxis PHP y JS. Auditoría: 60 PASS, 1 FAIL (creative_director.php requiere GD ausente), 5 BLOCKED (extensiones y MySQL). Sin prueba de navegador, LLM real ni publicación. No se han contratado servicios ni cambiado los controles de gasto.

### Fase 2 — realización de pizarras
Pizarra con textura y marco, cuatro estilos, composición por nodos, flechas y cuatro formatos. Previsualización Canvas, cámara automática o foco seleccionado mediante clic, duración por paso y exportación local PNG / MediaRecorder MP4 o WebM según navegador. El vídeo es silencioso y no se adjunta automáticamente; el documento editable usa capas equivalentes, no idénticas al Canvas. No se persisten ajustes de cámara. Pendiente aceptación navegador, MySQL, GD, locución y publicación real. Auditoría local 60 PASS, 1 FAIL (GD ausente), 5 BLOCKED. Sin gastos externos.

### Pizarras: audio
Grabación e importación local, mezcla de dos pistas y ajuste de duración incorporados. Sintaxis validada; aceptación en navegador y clonación neuronal pendientes.

### Personalización de pizarras
Colores, tipografía, textura, firma, guía segura orientativa y exportación/importación JSON de ajustes de realización. Los ajustes se aplican al render Canvas, no a las capas del editor gráfico. El JSON no contiene audio ni credenciales. Pendiente aceptación de navegador y persistencia de audio/proyectos en servidor.

## Revisión local ligera — 06/12/2026
Se conserva la arquitectura existente. La prueba neuronal acepta un endpoint HTTPS gratuito explícitamente confirmado, además del worker local opcional. La auditoría mantiene BLOCKED cuando falta inferencia real. Se evita heredar STUDIO_CONFIG en auditorías, y el health del worker devuelve 503 si faltan pesos. Véase LOCAL.md. No se ha ejecutado inferencia remota ni auditoría MySQL en el entorno de empaquetado.

## Auditoría e iteración · 11 de diciembre de 2026

### Estado real comprobado
- Código: PHP 8.3 sin framework, ~17.300 líneas en `src/`, 106 páginas en `public/`, ~1.900 líneas de JS, 155 suites de prueba (unitarias, integración MySQL, HTTP, navegador), 57 migraciones.
- Línea base ejecutada aquí (`sh bin/test.sh`, MariaDB de pruebas): todo pasa salvo **dos suites que ya fallaban antes de esta iteración** y las **BLOCKED** que necesitan servicios reales (Ollama, worker de imagen). Ver «Pruebas».
- Servicios reales: voz personal (ZipVoice-CA), Whisper/Piper, SearXNG y Ollama están preparados para Contabo + Coolify, pero desde este entorno no hay acceso SSH no interactivo al servidor (la clave requiere el agente de la titular). En esta iteración no se ha ejecutado ninguna inferencia remota.
- Gasto: **0 €**. No se ha tocado ninguna autorización de SpendGuard ni ningún endpoint de RunPod.

### Investigación (diciembre de 2026): voz personal en catalán
Objetivo: clonación y ajuste fino con licencia comercial, acento central, sin depender de servicios de suscripción.

| Opción | Catalán | Clonación | Licencia de pesos | Veredicto |
|---|---|---|---|---|
| **ZipVoice-CA** (ebellob, sobre ZipVoice de k2-fsa) | Sí, entrenado con Common Voice catalán depurado | Zero-shot + ajuste fino con la receta oficial | Apache-2.0 | **Se mantiene**: única opción encontrada con catalán nativo, clonación y uso comercial |
| Matxa-TTS multiaccent (BSC/Aina) | Sí, 4 acentos | No (voces fijas) | No comercial (voces de locutores) | Descartado |
| Matxa-TTS multispeaker / StyleTTS2 catalán (BSC) | Sí | No | Apache-2.0 / ficha contradictoria (GPL-3.0 frente a Apache) | Solo como voz genérica; no clona |
| X-Voice (F5-TTS multilingüe, 2026) | No (30 idiomas sin catalán) | Sí | CC BY-NC 4.0 | Descartado |
| Chatterbox Multilingual, Qwen3-TTS, VoxCPM2, CosyVoice 3 | No consta el catalán | Sí | MIT / Apache-2.0 | Descartados para catalán; candidatos para castellano/inglés |
| kNN-VC (conversión de voz) | Independiente del idioma | Conversión, no síntesis | Licencia por verificar | Reserva: Piper `ca` + conversión al timbre de la titular |

Conclusión: el camino correcto sigue siendo ZipVoice-CA (referencia → ajuste fino con el corpus propio). Lo que faltaba era **medir de forma comparable** si cada versión mejora; eso es lo que se ha construido.

### Hecho en esta iteración
1. **Prueba de referencia de la voz** (`voice_model_benchmark` en `src/PersonalVoice.php`; botón «Prova de referència» en `catalan-voice.php`): seis frases nunca grabadas, una por registro (conversa, narració, formació, publicitat, entusiasme, serenitat), que cubren l·l, ny, ix, ç, apóstrofos, cifras, preguntas y exclamaciones. Una sola síntesis; cada frase se recorta por sus tiempos y se transcribe por separado con el Whisper propio → WER por frase, media, peor registro, RTF y **ritmo** (palabras/minuto frente a las tomas reales de la titular). Las cifras se normalizan igual en la referencia y en la transcripción (antes «10» frente a «deu» contaba como error). Historial por versión. El conjunto tiene un hash: nunca se comparan pruebas de conjuntos distintos.
2. **Aviso antes de activar una versión peor** (`voice_benchmark_compare`): si se entiende peor que la activa (WER +0,05), si la titular la valora peor (−0,5/5) o si el ritmo se aleja del suyo (fuera de ×0,8–1,25), se muestra y se pide confirmación. No bloquea: la decisión es de la titular.
3. **Autocrítica de los agentes** (opcional por versión, `self_review`): cuando una entrega supera los controles deterministas, el mismo modelo la revisa como revisor exigente (fidelidad al encargo, concreción, marca, afirmaciones inventadas, canal, ortografía). Si pide cambios, el agente corrige **una sola vez** con sus herramientas y límites; si el revisor falla o responde fuera de protocolo, no bloquea una entrega válida. Solo se activa si caben revisión y corrección dentro del límite de iteraciones. Coste: una llamada más al modelo asignado (trazada en `ai_calls`).
4. **Evolución medible de los agentes** (`agent_scorecard`, sección «Evolución de la calidad» en `ai-agents.php`): por versión, entregas terminadas, entregas que superan los controles al primer intento, revisiones pedidas por la autocrítica, correcciones humanas, aprobaciones y rechazos, iteraciones. Puntuación = 60 % entregadas + 40 % primer intento; tendencia frente a la versión anterior solo con ≥ 5 encargos terminados por versión y ±10 puntos de diferencia. Indicador interno, explicado en pantalla.
5. **Pruebas que ya fallaban en `develop`, corregidas** (todas reproducidas antes en un `worktree` limpio de `HEAD`):
   - `open_image_routes.php`: el commit 34d6562 añadió tres formatos SDXL (cuadrado, horizontal, vertical) pero la prueba seguía esperando 2 rutas. Ahora verifica las 5.
   - `creative_director.php`: un cliente con dos fotos dejó de recibir el collage porque un concepto posterior de la misma familia lo superaba por azar (0,07 puntos). Ahora los conceptos que usan todas las fotos aportadas tienen prioridad.
   - `tests/http/starter_library.php`: el commit d1e5a51 dejó de llamar «vídeo real» a un montaje de imágenes IA (correcto y más honesto); la prueba esperaba la etiqueta antigua. Ahora exige «Montaje · imágenes IA» cuando no hay movimiento neuronal declarado.
   - `tests/http/campaign_flow.php` y `tests/http/graphic_flow.php`: «Preparar y publicar» y «Publicar» llevan ahora a `publish-review.php` (commit a6805fd y siguientes); las pruebas esperaban las rutas antiguas. Se mantiene la comprobación de que no se duplica el borrador.

### Observaciones pendientes
- **Fallos que siguen abiertos (previos a esta iteración):**
  - `tests/http/graphic_flow.php`, tras corregir la redirección: «autofix resolves it» — la corrección automática agranda un texto diminuto a 22 px y después lo reduce para que no se superponga, y el problema no queda resuelto. Es un fallo real de `design_autofix` (dos reglas que se anulan), no de la prueba.
  - `tests/http/customer_workspace.php`: «proposal labels unfinished image slot» — una propuesta propia con hueco de imagen pendiente no aparece en `proposals.php?templates=1`. No es la paginación (también falla filtrando «mías»); falta localizar el filtro que la descarta.
  - `tests/integration/knowledge_indexing.php`: aserción de tiempo («request returns at once», 2,6–3,1 s en este portátil con 3 GB de RAM y otras suites en marcha). Probablemente sensible a la carga; hay que medirla aislada antes de cambiar el umbral.
- **Trabajo concurrente en `develop`:** durante esta sesión llegaron 26 commits de `origin/develop` y un proceso local ejecutó `git stash` + `git pull --ff-only` varias veces. Los cambios sin confirmar de esta iteración quedaron guardados en un `stash` y se reaplicaron sin conflictos. Si ese proceso es automático, conviene que no guarde cambios ajenos sin avisar, o que trabaje en un clon separado.
- `creative_director.php` informa de que la peor puntuación de revisión en la matriz forzada concepto × formato × paleta es 58/100 (sin errores bloqueantes; el documento del 6/12 hablaba de 93). Hay que revisar qué conceptos nuevos la bajan.
- En la raíz hay siete `AUDITORIA-*.txt` y muchos `RELEASE-*.md` casi idénticos. No se han borrado (ningún recurso se pierde sin decisión), pero conviene consolidarlos.

### Prioridades siguientes
1. **Desplegar y validar la voz en Contabo** (requiere a la titular: acceso al servidor o ejecutar `deployment/zipvoice/install.sh` desde Coolify) y pasar la «Prova de referència» a la versión de referencia actual → primera medida real.
2. Corpus guiado hasta 30 min y ajuste fino con presupuesto explícito (el worker existe pero nunca se ha ejecutado).
3. Oficina: zoom, movimiento natural y estados ligados a ejecuciones reales (los datos ya llegan a `office_snapshot`; falta la capa visual).
4. Plantillas de agentes con autocrítica activada por defecto una vez medido el coste real con el modelo propio.
5. Revisión de la puntuación de diseño y consolidación de documentos de auditoría.
