---
title: Eveliax Image Worker
sdk: docker
app_port: 7860
pinned: false
license: mit
---

# Worker de imagen de Eveliax Creative Studio

Quita fondos (IS-Net, Apache-2.0, vía la versión ONNX publicada por rembg, MIT) y amplía imágenes (Real-ESRGAN `realesr-general-x4v3`, BSD-3-Clause), todo en CPU y sin PyTorch. Los pesos se descargan al construir la imagen y se comprueban con SHA-256 (`models.py`).

## Despliegue remoto

Usa `deploy/cpu-worker/README.md` en un VPS x86-64. Hugging Face Docker Spaces no se considera gratuito: la cuenta puede exigir PRO. No contratar ni activar hardware sin autorización. Verifica las licencias de los pesos antes del uso comercial.

## En tu propio equipo

```sh
docker build -t eveliax-image-worker .
docker run -d -p 127.0.0.1:7860:7860 -e WORKER_TOKEN=$(openssl rand -hex 24) eveliax-image-worker
```

## Prueba de aceptación

```sh
pip install -r requirements.txt
MODEL_DIR=/tmp/models python models.py && MODEL_DIR=/tmp/models python test_local.py
```

Comprueba autenticación, recorte (alfa del sujeto > 200 y del fondo < 40) y ampliación ×4 (PSNR igual o mejor que bicúbico).

## Servicio persistente integrado
Desde la raíz del proyecto: `bash bin/image-service.sh up`. Véase `LOCAL.md` para configuración y operación en cualquier entorno. La credencial se conserva en `.image-worker.env` (no versionada).
