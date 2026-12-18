# Vídeo neuronal: calidad, dirección de cámara y validación

Fecha: 2026-12-18. Estado: implementado y probado con vídeos sintéticos y servicios simulados. **No se ha lanzado ninguna generación facturable.** Las pruebas reales esperan autorización (ver «Validación pendiente»).

## 1. Por qué el trabajo #7 parecía una foto animada

El trabajo #7 (recurso #54) fue la prueba de aceptación del motor de vídeo. Su resultado: 544×960, 3,04 s, 73 fotogramas a 24 fps, desplazamiento visual mediano de 1,65 px y casi ningún acercamiento de cámara. Las causas están en el código anterior, no en el azar:

| Causa | Antes | Ahora |
|---|---|---|
| Perfil | `draft`: 544×960, 73 fotogramas, **16 pasos** | La aceptación usa `standard`: 704×1280, 121 fotogramas (5 s), **30 pasos** |
| Cámara | Solo «slow camera push-in» al final del prompt | Dirección explícita (movimiento + intensidad), escrita en el prompt y, con A14B e imagen de referencia, como trayectoria real de cámara (Fun Camera) |
| Movimiento de la escena | No se pedía de forma explícita | Se pide (`natural`/`lively`) y se mide |
| Prompt negativo | Genérico | El oficial de Wan (incluye «静态, 画面静止», es decir, estático e imagen fija) y añadidos en inglés |
| Control de calidad | Solo rechazaba fotogramas uniformes o congelados | Flujo óptico: cámara global, movimiento local, coherencia y cumplimiento de lo pedido; nivel técnico separado del comercial |

Con el control anterior, un clip prácticamente estático **pasaba**. Ahora se rechaza comercialmente. La prueba `tests/integration/neural_directed_quality.php` reproduce un caso como el #7 (un acercamiento del 2 % y una escena quieta) y comprueba que el veredicto es `rejected` y que se nombra el motivo.

Para medir el #54 real sin coste (solo CPU del servidor, sin cambios en la base de datos):

```
docker exec -it <contenedor-app> php bin/neural-video-qa.php 54 --camera=push_in --motion=natural
```

## 2. Qué hace ahora una toma de vídeo

Cada toma lleva una **dirección** validada (`src/NeuralDirection.php`):

- **Cámara:** `static`, `push_in`, `pull_out`, `pan_left`, `pan_right`, `tilt_up`, `tilt_down`, `orbit`, `roll`, `handheld`, `tracking`.
- **Intensidad:**
  - `subtle`: unos 7 % del encuadre;
  - `medium`: unos 12 %;
  - `strong`: unos 20 %.
- **Movimiento de la escena:**
  - `still`: solo cámara;
  - `natural`: elementos que se mueven por su cuenta, unos 12 % de la imagen;
  - `lively`: unos 25 %.
- **Duración:** 5 s, o 10 s cuando el perfil lo permite.

Se rechaza «cámara fija + escena quieta»: eso no es un vídeo.

Producción directa, propuestas automáticas, el agente (`create_video`) y la prueba de aceptación envían siempre una dirección. En producción, el movimiento se lee del brief si está escrito (en castellano, catalán o inglés: «acercamiento», «travelling», «panorámica a la derecha», «cámara fija»…). Si no está escrito, se usa un acercamiento medio con movimiento natural.

### Perfiles

| Perfil | Motor | Salida | Pasos · CFG · shift · sampler | Duración | Tope por toma | Coste máx. (tarifa actual, 209 µUSD/s) |
|---|---|---|---|---|---|---|
| Borrador | Wan 2.2 TI2V 5B | 544×960, 24 fps | 20 · 5 · 8 · uni_pc/simple | 5 s | 600 s | 0,139 USD |
| Estándar | Wan 2.2 TI2V 5B | 704×1280, 24 fps | 30 · 5 · 5 · uni_pc/simple | 5 s / 10 s | 1200 / 2400 s | 0,264 / 0,515 USD |
| Profesional | Wan 2.2 TI2V 5B | 1080×1920 (Real-ESRGAN ×2) | 50 · 5 · 5 · uni_pc/simple | 5 s / 10 s | 2100 / 3600 s | 0,452 / 0,766 USD |
| Cinematográfico | Wan 2.2 A14B (expertos de ruido alto y bajo) | 1080×1920, 16 fps (24 fps opcional) | 40 · 3,5 · 8 · euler/simple | 5 s | 2700 s | 0,578 USD |

Los costes incluyen 65 s de arranque y espera. Son máximos (lo que se retiene); la factura real suele ser menor.

- **10 s:** dos segmentos encadenados. El segundo parte del último fotograma del primero, y la unión se mide.
  - El cinematográfico no ofrece 10 s: dos segmentos A14B (4800 s) superan el máximo de 3600 s por petición que admite la plataforma.
- **Imagen de referencia:** todos los perfiles aceptan una imagen de la marca como primer fotograma. Con el cinematográfico, además, se usa Wan 2.2 Fun Camera A14B: la trayectoria de cámara (acercamiento, alejamiento, paneos y giros) entra como condición del modelo, no solo como texto.
- **Reescalado neuronal:** Real-ESRGAN x2plus (BSD-3-Clause), solo en tomas de un segmento. En 10 s se usa lanczos, y la procedencia lo declara.
- **Interpolación de 16 a 24 fps** (solo A14B): se usa FFmpeg `minterpolate`, que no es neuronal. Está **desactivada por defecto** (`STUDIO_NEURAL_INTERPOLATION=1` para activarla).
  - Medido aquí: 348 s de CPU para un clip de 5 s a 1080×1920, con otra carga en paralelo. En Contabo no está medido.
  - Activada, se conserva solo si la coherencia medida no empeora. Si empeora, o si está desactivada, se entrega a 16 fps y la procedencia lo indica.
  - Se descartó RIFE: requiere un nodo personalizado que no podemos probar sin GPU.
- **Cámara en postproducción:** si el modelo no hizo el acercamiento, alejamiento, paneo o tilt pedido y la dirección lo permite (`camera_assist`), se añade un reencuadre suave con FFmpeg.
  - Queda etiquetado como `camera_motion_source = virtual_post`, «Movimiento añadido en postproducción, no generado por el modelo».
  - La órbita, el giro, la cámara en mano y el travelling no se simulan nunca: necesitan paralaje real.
  - La prueba de aceptación desactiva esta ayuda para medir el modelo tal cual.

## 3. Medición (`src/NeuralMotion.php`)

Se mide en la CPU, en menos de un segundo por clip, sobre fotogramas de 128 px de lado corto:

1. **Flujo óptico** por emparejamiento de bloques de 16 px, en dos niveles de pirámide y con refinamiento subpíxel. Se analizan 8 pares de fotogramas separados 1/3 s y se ignoran las zonas sin textura.
2. **Cámara global:** ajuste robusto de similitud (traslación, zoom y giro) con descarte iterativo de valores atípicos. Da el zoom total, el desplazamiento lateral y vertical, el giro y la oscilación.
3. **Movimiento local:** lo que queda tras quitar la cámara. Un bloque se considera activo si se mueve al menos un 1,5 % del ancho del encuadre por segundo, sea cual sea la resolución. Se exige que el movimiento se sostenga en al menos 3 tramos.
4. **Coherencia temporal**, sobre todos los fotogramas:
   - parpadeo: oscilación de la luminancia respecto a su tendencia;
   - cortes bruscos;
   - si la unión entre segmentos es visible;
   - residuo tras compensar el movimiento.
5. **Cumplimiento:** cada propiedad pedida se compara con lo medido.
   - El acercamiento medio exige al menos un 6 % de zoom y en el signo correcto.
   - Un paneo a la derecha exige que el contenido se desplace hacia la izquierda.
   - Una cámara fija exige que la cámara se mueva menos de un 3,5 %.
   - Además: movimiento de la escena, parpadeo ≤ 6, ningún corte y la unión invisible.
6. **«Prácticamente estático»:** cámara por debajo del 2 %, menos del 5 % de la imagen con movimiento propio y menos de 0,5 px por fotograma. Si se cumple, se rechaza siempre.

### Tres veredictos separados

| Nivel | Qué certifica | Dónde se ve |
|---|---|---|
| Técnico | Que el MP4 decodifica, con el códec, la resolución y la duración esperados, y que no está congelado ni uniforme. Si falla, el trabajo falla. | `neural_quality.technical` |
| Movimiento | Las métricas anteriores | `neural_quality.motion` |
| Comercial | `candidate` si se cumple todo lo pedido; `rejected` con los motivos si no. **Nunca `approved`**: el realismo, la estética y la fidelidad al sentido del prompt requieren revisión visual. | `neural_jobs.quality_status` y `quality_note`; procedencia `validation` |

Un clip `rejected` se guarda en la biblioteca, porque se ha pagado, pero no se usa como vídeo neuronal:

- la producción monta el plano con animación de cámara sobre la imagen, declarada como tal, o falla con el motivo;
- el catálogo no lo admite.

El centro de modelos muestra por separado la validación técnica y la calidad audiovisual.

### Calibración (sin GPU)

`tests/neural_motion.php` genera vídeos sintéticos con resultado conocido y comprueba que:

- una foto fija se rechaza;
- un 3 % de zoom no cumple un acercamiento medio;
- un 15 % sí cumple, y no se acepta como alejamiento;
- un paneo se mide como paneo y en el sentido correcto;
- con la cámara fija y objetos en movimiento se mide movimiento local sin cámara;
- la cámara y el movimiento local se separan cuando coinciden;
- se detectan el parpadeo y un corte;
- una cadena continua de 10 s no tiene unión visible y un salto sí;
- la cámara en postproducción produce un acercamiento medible, pero no sustituye al movimiento de la escena.

**Límite honesto:** estos umbrales están calibrados con material sintético. Hay que revisarlos con los primeros clips reales (paso 2 de la validación).

## 4. Comparativa de modelos

| Modelo | Licencia | Uso comercial | Estado en la plataforma |
|---|---|---|---|
| Wan 2.2 TI2V 5B | Apache-2.0 | Sí | Operativo (borrador, estándar y profesional). Cámara por prompt. |
| Wan 2.2 T2V/I2V A14B | Apache-2.0 | Sí | Implementado (cinematográfico). Bloqueado hasta tener los pesos en un volumen. |
| Wan 2.2 Fun A14B Control Camera | Apache-2.0 | Sí | Implementado: trayectorias reales de cámara con imagen de referencia. Mismo bloqueo. |
| Kandinsky 5 (vídeo con audio) | MIT | Sí | Ya integrado como motor audiovisual aparte (`video_av`). |
| LTX-2 | LTX-2 Community | Licencia de pago para entidades con ≥10 M USD de ingresos | No incluido: hay que revisar las condiciones por cliente. |
| HunyuanVideo 1.5 | Tencent Hunyuan Community | **No en la UE**, el Reino Unido ni Corea del Sur | Excluido. |
| CogVideoX 1.5 | Propia | Requiere registro, y otra licencia por encima de 1 M de visitas al mes | Excluido. |
| SkyReels V2 | Skywork | Condiciones propias | Excluido hasta revisarlas. |
| Mochi | Acceso restringido; condiciones no verificadas | — | Excluido. |

Respecto a Runway o Kling: el 5B con cámara por prompt no llega a su nivel. Lo que más acerca a ese nivel con modelos abiertos es el A14B con Fun Camera y una imagen de referencia de calidad, más el reescalado. No hay medición propia que lo demuestre todavía; es el objetivo del paso 3.

La comparación se hace con `bin/video-benchmark.php`:

- `--plan` muestra la matriz de 4 escenarios (producto, calle, paisaje y retrato) por perfil, con el coste máximo y la disponibilidad, sin gastar nada;
- `--report` compara las métricas de las tomas ya hechas;
- `--enqueue` solo encola si se confirma el total exacto del plan, y cada trabajo sigue necesitando la autorización de gasto.

## 5. Validación pendiente (requiere tu autorización)

Comprobado ya, sin coste:

- grafos de ComfyUI con solo nodos nativos, el contrato del worker y los nodos de cámara y reescalado (`tests/neural_video_shot.php` y `gpu-workers/comfyui/test_local.py`);
- métricas sobre vídeo sintético;
- el flujo completo con RunPod simulado.

Los nodos de cámara existen en el ComfyUI fijado (9d1abc0). Su ejecución real con los pesos **no se ha comprobado**.

| Paso | Qué | Tope | Coste máx. | Autorización necesaria |
|---|---|---|---|---|
| 0 | Medir el #54 actual con `bin/neural-video-qa.php` | CPU del servidor | 0 | Ninguna; solo ejecutar el comando en el contenedor |
| 1 | Prueba de aceptación de vídeo (estándar, acercamiento medio, escena natural, sin ayuda de postproducción) | 1200 s | 0,264 USD | Concesión de RunPod para «video», ≥ 0,27 USD por petición |
| 2 | Matriz estándar (4 escenarios) y profesional del escenario de producto | 4×1200 + 2100 s | 1,508 USD | Concesión total ≥ 1,51 USD, ≥ 0,46 USD por petición |
| 3 | Cinematográfico (A14B) | — | Almacenamiento de unos 95 GB en un volumen de red: según la tarifa publicada que cita el README del worker (unos 0,07 USD por GB y mes), **unos 6,7 USD al mes, por verificar en RunPod**. Más un pod temporal para la descarga y 0,578 USD por toma. | Contratar el volumen (es un gasto recurrente), descargar con `fetch_models.sh … models-a14b.txt` y fijar `STUDIO_NEURAL_A14B_READY=1` |

Nada de esto se lanza automáticamente.

Recomendación: hacer primero el paso 0, después el 1 y revisar los umbrales con ese clip antes de autorizar el 2. El paso 3 solo tiene sentido si el 2 confirma que el 5B no basta para el nivel comercial buscado.

Despliegue del worker: los cambios de `gpu-workers/comfyui` requieren una nueva imagen (`bin/gpu-release.sh`), que es una compilación, no una inferencia. Hasta que el endpoint de vídeo use la imagen nueva: las tomas de 10 s y los perfiles profesional y cinematográfico fallarían en la validación previa del worker («node not allowed» o «comfyui missing model»); y la imagen actual ignora el `timeout` por trabajo y corta a los 900 s de su `JOB_TIMEOUT`, por lo que una toma estándar (tope 1200 s) podría fallar por tiempo. **Publicar la imagen antes del paso 1.** No hay gasto silencioso: la validación previa ocurre antes de que ComfyUI ejecute nada, aunque el arranque del worker sí se factura.
