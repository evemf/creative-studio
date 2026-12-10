# Worker de diseño sonoro (RunPod Serverless)

Dos imágenes con el mismo `handler.py` (dependencias incompatibles entre sí):

| Imagen | Motor | Licencia código / pesos | Uso | Límites |
|---|---|---|---|---|
| `Dockerfile.sfx` | MOSS-SoundEffect v2.0 (`OpenMOSS-Team/MOSS-SoundEffect-v2.0`, rev. `517659d`) | Apache-2.0 / Apache-2.0 | Efectos y ambientes (restaurante, lluvia, ciudad…) | 1–30 s, 48 kHz |
| `Dockerfile.music` | ACE-Step v1 3.5B (`ACE-Step/ACE-Step-v1-3.5B`, rev. `82cd0d7`) | Apache-2.0 / Apache-2.0 | Música instrumental o cantada | 5–240 s |

Comprobado el 10/12/2026 en las fichas de Hugging Face y los `pyproject.toml`/`setup.py` de los repositorios fijados.
Stable Audio Open (licencia comunitaria con umbral de ingresos), AudioLDM2 y MusicGen (pesos no comerciales) se descartan.

## Construir y publicar (en una máquina con Docker, no en el portátil si no tiene espacio)

```sh
# Desde la raíz del repositorio
docker build -f gpu-workers/audio/Dockerfile.sfx   -t ghcr.io/<usuario>/studio-audio-sfx:1 .
docker build -f gpu-workers/audio/Dockerfile.music -t ghcr.io/<usuario>/studio-audio-music:1 .
docker push ghcr.io/<usuario>/studio-audio-sfx:1 && docker push ghcr.io/<usuario>/studio-audio-music:1
```

## Endpoint en RunPod (sin coste hasta que llega un trabajo)

- Serverless → New Endpoint → imagen anterior. GPU de 24 GB (L4/A5000/3090) para `sfx`; 24 GB para `music`.
- **Active workers = 0**, Max workers = 1, Idle timeout = 5 s, Execution timeout = 300 s, FlashBoot activado.
- Registra el endpoint en Superadministración → GPU con capacidad `sfx` o `music` y su precio por segundo.
- Antes de cualquier envío: tarifa verificada (`spend.php`), autorización aprobada y saldo de RunPod verificado
  (`php bin/spend.php runpod-verify --autoreload-off`). Sin ello la plataforma no envía nada.

## Prueba sin GPU

```sh
python3 -m venv /tmp/aw && /tmp/aw/bin/pip install huggingface_hub && /tmp/aw/bin/python test_local.py
```
