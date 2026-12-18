# Worker de vídeo neuronal (RunPod Serverless · ComfyUI)

ComfyUI fijado (commit `9d1abc0a`, GPL-3.0, ejecutado como servicio aislado) **sin nodos personalizados**.
`handler.py` solo admite las clases de nodo de `ALLOWED_NODES`, nombres de modelo `*.safetensors` (y `*.pth` solo para `UpscaleModelLoader`), imágenes de entrada
`studio-<32 hex>.(png|jpg)` y devuelve los archivos generados en base64 (máx. 18 MB).

Modelo: **Wan 2.2 TI2V 5B** (Apache-2.0) — texto a vídeo e imagen a vídeo en un único modelo. Pesos de
`Comfy-Org/Wan_2.2_ComfyUI_Repackaged` verificados por SHA-256 (`models.txt`): ~18 GB en total, más Real-ESRGAN x2plus
(BSD-3-Clause, 67 MB) para el reescalado neuronal.

Perfiles (definidos en `src/NeuralDirection.php`; cada toma lleva dirección de cámara y de escena, y se mide al recibirla):

| Perfil | Motor | Resolución generada → entregada | Fotogramas | Pasos · CFG · shift · sampler | Duración | Límite por toma |
|---|---|---|---|---|---|---|
| draft | 5B | 544×960 | 121 @ 24 fps | 20 · 5 · 8 · uni_pc | 5 s | 600 s |
| standard | 5B | 704×1280 | 121 @ 24 fps | 30 · 5 · 5 · uni_pc | 5 / 10 s | 1200 s por segmento |
| professional | 5B | 704×1280 → 1080×1920 (Real-ESRGAN ×2) | 121 @ 24 fps | 50 · 5 · 5 · uni_pc | 5 / 10 s | 1800 s por segmento (+300 s reescalado) |
| cinematic | A14B (alto/bajo ruido) | 720×1280 → 1080×1920 | 81 @ 16 fps (24 fps opcional en Studio) | 40 · 3,5 · 8 · euler | 5 s | 2400 s (+300 s) |

- **10 s**: dos segmentos encadenados; el segundo parte del último fotograma del primero (`ImageFromBatch`/`ImageBatch`, nodos nativos).
  Con 10 s el reescalado es lanczos (declarado como no neuronal).
- **Cámara real**: con imagen de referencia, el perfil cinematográfico usa Wan 2.2 Fun Camera A14B (`WanCameraEmbedding`,
  trayectorias Zoom In/Out, Pan, giro). El 5B solo recibe la cámara por el prompt.
- **Cinematográfico**: necesita los pesos de `models-a14b.txt` (~95 GB) en un **volumen de red** (coste de almacenamiento de RunPod,
  pendiente de autorización) y `STUDIO_NEURAL_A14B_READY=1`. Sin ello la plataforma lo bloquea; nunca lo sustituye por otro modelo.
- Cada trabajo envía su `timeout` (60–`MAX_JOB_TIMEOUT`, por defecto 5400 s); RunPod recibe el mismo límite como `executionTimeout`.
- Si el MP4 supera `MAX_OUTPUT_BYTES` (18 MB), el worker lo recodifica en H.264 (CRF 19 → 22 → 25, mismos fotogramas, sin cambiar el tamaño)
  y, si aun así no cabe, devuelve `output too large`.

## Despliegue

La construcción por GitHub usa `BAKE_MODELS=1` por defecto: incluye pesos verificados en la imagen, sin requerir un volumen contratado. Usar `--build-arg BAKE_MODELS=0` únicamente si se provisiona un volumen explícitamente. Reservar 50 GB de disco de contenedor como margen inicial; comprobar tamaño y arranque reales.

1. **Pesos en la imagen** (sin coste de almacenamiento en RunPod; imagen ~25 GB, arranque en frío más lento):
   `docker build -f gpu-workers/comfyui/Dockerfile --build-arg BAKE_MODELS=1 -t ghcr.io/<usuario>/studio-comfyui:1-wan22 .`
2. **Volumen de red** (~20 GB ≈ 1,4 USD/mes según la tarifa publicada de RunPod; arranque más rápido):
   construir con `--build-arg BAKE_MODELS=0` y `bash fetch_models.sh /runpod-volume/models` una vez desde un pod temporal conectado al volumen.

Endpoint: GPU de 24 GB o más, **Active workers = 0**, Max workers = 1, Idle timeout 5 s, FlashBoot.
Regístralo en Superadministración → GPU con capacidad **Vídeo** y su precio por hora. Antes de cualquier envío:
tarifa verificada, autorización de gasto del cliente, saldo de RunPod verificado (`php bin/spend.php runpod-verify --autoreload-off`)
y `STUDIO_GENERATION_FREE_ONLY=0`. Sin todo ello la plataforma no envía nada.

Prueba sin GPU: `python3 test_local.py` (ComfyUI simulado; valida el contrato del handler).
