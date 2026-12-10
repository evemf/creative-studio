# Worker de vídeo neuronal (RunPod Serverless · ComfyUI)

ComfyUI fijado (commit `9d1abc0a`, GPL-3.0, ejecutado como servicio aislado) **sin nodos personalizados**.
`handler.py` solo admite las clases de nodo de `ALLOWED_NODES`, nombres de modelo `*.safetensors`, imágenes de entrada
`studio-<32 hex>.(png|jpg)` y devuelve los archivos generados en base64 (máx. 18 MB).

Modelo: **Wan 2.2 TI2V 5B** (Apache-2.0) — texto a vídeo e imagen a vídeo en un único modelo. Pesos de
`Comfy-Org/Wan_2.2_ComfyUI_Repackaged` verificados por SHA-256 (`models.txt`): ~18 GB en total.

| Preset | Resolución | Fotogramas | Duración | Límite de ejecución enviado |
|---|---|---|---|---|
| draft | 544×960 | 73 @ 24 fps | 3 s | 420 s |
| standard | 704×1280 | 121 @ 24 fps | 5 s | 900 s |

## Opciones de despliegue (requieren tu autorización: ninguna se ha contratado)

1. **Pesos en la imagen** (sin coste de almacenamiento en RunPod; imagen ~25 GB, arranque en frío más lento):
   `docker build -f gpu-workers/comfyui/Dockerfile --build-arg BAKE_MODELS=1 -t ghcr.io/<usuario>/studio-comfyui:1-wan22 .`
2. **Volumen de red** (~20 GB ≈ 1,4 USD/mes según la tarifa publicada de RunPod; arranque más rápido):
   imagen sin pesos y `bash fetch_models.sh /runpod-volume/models` una vez desde un pod temporal conectado al volumen.

Endpoint: GPU de 24 GB o más, **Active workers = 0**, Max workers = 1, Idle timeout 5 s, FlashBoot.
Regístralo en Superadministración → GPU con capacidad **Vídeo** y su precio por hora. Antes de cualquier envío:
tarifa verificada, autorización de gasto del cliente, saldo de RunPod verificado (`php bin/spend.php runpod-verify --autoreload-off`)
y `STUDIO_GENERATION_FREE_ONLY=0`. Sin todo ello la plataforma no envía nada.

Prueba sin GPU: `python3 test_local.py` (ComfyUI simulado; valida el contrato del handler).
