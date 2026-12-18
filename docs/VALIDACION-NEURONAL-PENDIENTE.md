# Validación neuronal con coste: preparada, no ejecutada

Fecha: 2026-12-17.

La autorización anterior de RunPod (1,00 USD, del 2026-12-10) **caducó el 2026-12-17 a las 23:59 UTC**. En ese periodo se gastaron 0,733 USD: 0,140 USD con la concesión de voz y 0,593 USD con la del cliente.

No se ha lanzado ningún trabajo con coste. Este documento fija qué se probaría, el coste máximo y la autorización que hace falta.

## Precio de referencia

Los cuatro endpoints existentes (Voice, Music, SFX y Video) tienen registrada la misma tarifa: **209 µUSD/s, es decir, 0,75 USD por hora de GPU**. Se factura por segundo de worker activo, arranque en frío incluido. Ningún endpoint mantiene workers mínimos (`workersMin 0`).

## Plan (un trabajo por línea, secuencial, sin reintentos automáticos)

| # | Prueba | Endpoint | Tope por trabajo | Coste máx. |
|---|---|---|---|---|
| 1 | Locución en catalán (frase de marca de EveliaX), voz sintética | Eveliax Voice | 150 s | 0,032 USD |
| 2 | Locución en castellano | Eveliax Voice | 150 s | 0,032 USD |
| 3 | Locución en inglés | Eveliax Voice | 150 s | 0,032 USD |
| 4 | Música de 30 s para un reel | Eveliax Music | 240 s | 0,050 USD |
| 5 | Efecto de sonido (transición) | Eveliax SFX | 180 s | 0,038 USD |
| 6 | Vídeo neuronal Wan 2.2 TI2V-5B, perfil estándar, 5 s, acercamiento y movimiento de escena medidos (ver `docs/VIDEO-NEURONAL-CALIDAD.md`) | Eveliax Video | 1200 s | 0,251 USD |
| | **Total máximo** | | | **0,44 USD** |

**Concesión propuesta** (actualizada el 2026-12-18: la prueba de vídeo pasa del borrador de 3 s, que solo validaba conectividad, al perfil estándar medido): comodín de RunPod para la plataforma con un **máximo total de 0,45 USD** y **0,27 USD por petición**, que caduca a las 48 h. Si un trabajo agota su tope, se cancela y se informa como fallo; no se repite sin una nueva autorización.

## Lo que no se puede validar sin crear recursos nuevos

**Sincronización labial (avatar que habla).** El worker `gpu-workers/musetalk` existe y está probado con servicios simulados, pero no hay ningún endpoint de RunPod que lo ejecute. Validarlo exige:

1. publicar la imagen (GitHub Actions; puede consumir minutos y almacenamiento de GHCR);
2. crear un endpoint nuevo con `workersMin 0`;
3. aprobar un tope aparte: 1 trabajo de 420 s es como máximo 0,09 USD a la misma tarifa;
4. activar `STUDIO_MUSETALK_COMMERCIAL_APPROVED=1` una vez revisadas las licencias de la tabla.

Ninguno de estos pasos se ha dado.

## Licencias revisadas hoy (Hugging Face / GitHub)

| Modelo | Origen | Licencia | Uso en la UE |
|---|---|---|---|
| Wan 2.2 TI2V-5B / I2V-A14B | Alibaba | Apache-2.0 | Sí |
| ZipVoice (voz en catalán, autoalojada en CPU) | k2-fsa / Xiaomi | Apache-2.0 | Sí |
| CosyVoice2-0.5B | Alibaba FunAudioLLM | Apache-2.0 | Sí (no integrado) |
| MuseTalk 1.5 (lip sync) | Tencent Music Lyra Lab | MIT (código y pesos) | Sí. Revisar las dependencias: VAE de SD (OpenRAIL-M), Whisper (MIT), DWPose (Apache-2.0) |
| InfiniteTalk | MeiGen-AI | Apache-2.0 | Sí (alternativa candidata, no integrada) |
| LatentSync 1.6 | ByteDance | OpenRAIL++ | Con restricciones de uso |
| HunyuanVideo-Avatar | Tencent | Hunyuan Community | **No**: la licencia excluye expresamente la UE, el Reino Unido y Corea del Sur |

## Sin coste (ya disponible)

- Voces Piper en catalán, castellano e inglés, y ZipVoice en catalán, en la CPU de Contabo: `php bin/model-acceptance.php --group=voice`.
- Imagen FLUX.2 [klein] con la capa gratuita de Cloudflare: `php bin/model-acceptance.php --run=cloudflare-klein --actor=ID`.
- La animación de cámara sobre una imagen estática queda registrada con `motion=camera` y con la nota «Animación de cámara sobre imagen; no es vídeo neuronal» (`src/DirectProduction.php`). El catálogo rechaza admitirla como clip neuronal (`src/CatalogueAdmission.php`).

## Para ejecutar el plan (solo con autorización expresa)

1. En Studio, ve a **Gastos → Autorizaciones** y crea una concesión RunPod `*` para la plataforma: total 0,45 USD, 0,27 USD por petición, caducidad de 48 h. Después apruébala.
2. Lanza las pruebas 1 a 6 desde el editor (voz, música, SFX y «Vídeo neuronal»), de una en una.
3. Comprueba el resultado con `php bin/health.php --neural` y en **Gastos** (coste real de cada trabajo).
