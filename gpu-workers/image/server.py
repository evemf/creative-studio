"""Eveliax image worker: background removal (IS-Net) and upscaling (Real-ESRGAN).

Runs on CPU (Hugging Face Space "CPU basic", free) or any Docker host.
  GET  /health                       -> status, models, versions (no auth)
  POST /v1/remove-background         -> PNG with alpha       (Bearer token)
  POST /v1/upscale?scale=2|4         -> PNG                  (Bearer token)
Requests are processed one at a time per CPU slot (WORKER_CONCURRENCY); a busy
worker answers 503 so the platform retries later instead of piling up memory.
"""
import asyncio
import hmac
import io
import os
import time

import numpy as np
import onnxruntime as ort
from fastapi import FastAPI, File, HTTPException, Request, Response, UploadFile
from PIL import Image, ImageOps

import models

TOKEN = os.environ.get("WORKER_TOKEN", "")
MAX_PIXELS = int(os.environ.get("MAX_PIXELS", str(4096 * 4096)))
MAX_UPSCALE_SIDE = int(os.environ.get("MAX_UPSCALE_SIDE", "1280"))
SLOTS = asyncio.Semaphore(int(os.environ.get("WORKER_CONCURRENCY", "1")))
Image.MAX_IMAGE_PIXELS = MAX_PIXELS
app = FastAPI(title="Eveliax image worker", docs_url=None, redoc_url=None)
_sessions: dict = {}


def session(name: str) -> ort.InferenceSession:
    if name not in _sessions:
        path = models.fetch("isnet-general-use.onnx") if name == "isnet" else models.realesrgan_onnx()
        opts = ort.SessionOptions()
        opts.intra_op_num_threads = int(os.environ.get("THREADS", "2"))
        _sessions[name] = ort.InferenceSession(str(path), opts, providers=["CPUExecutionProvider"])
    return _sessions[name]


def authorize(request: Request) -> None:
    if len(TOKEN) < 32:
        raise HTTPException(503, "WORKER_TOKEN no configurado (mínimo 32 caracteres)")
    got = request.headers.get("authorization", "")
    if not hmac.compare_digest(got.encode(), f"Bearer {TOKEN}".encode()):
        raise HTTPException(401, "No autorizado")


async def read_image(file: UploadFile) -> Image.Image:
    data = await file.read(40 * 1024 * 1024 + 1)
    if len(data) > 40 * 1024 * 1024:
        raise HTTPException(413, "Imagen demasiado grande")
    try:
        img = Image.open(io.BytesIO(data))
        img = ImageOps.exif_transpose(img)
        img.load()
    except Exception:
        raise HTTPException(415, "Formato de imagen no válido")
    return img


def png(img: Image.Image) -> Response:
    buf = io.BytesIO()
    img.save(buf, "PNG", optimize=False)
    return Response(buf.getvalue(), media_type="image/png")


def remove_background(img: Image.Image) -> Image.Image:
    rgb = img.convert("RGB")
    x = np.asarray(rgb.resize((1024, 1024), Image.LANCZOS), dtype=np.float32) / 255.0
    x = ((x - 0.5) / 1.0).transpose(2, 0, 1)[None]
    s = session("isnet")
    pred = s.run(None, {s.get_inputs()[0].name: x})[0][0, 0]
    pred = (pred - pred.min()) / max(1e-6, float(pred.max() - pred.min()))
    mask = Image.fromarray((pred * 255).astype(np.uint8)).resize(rgb.size, Image.LANCZOS)
    out = rgb.convert("RGBA")
    out.putalpha(mask)
    return out


def upscale(img: Image.Image, scale: int) -> Image.Image:
    rgb = img.convert("RGB")
    if max(rgb.size) > MAX_UPSCALE_SIDE:
        raise HTTPException(413, f"Para ampliar, el lado mayor debe ser de hasta {MAX_UPSCALE_SIDE} px")
    a = np.asarray(rgb, dtype=np.float32).transpose(2, 0, 1)[None] / 255.0
    s = session("esrgan")
    tile, pad = 256, 12
    _, _, h, w = a.shape
    out = np.zeros((1, 3, h * 4, w * 4), dtype=np.float32)
    for y in range(0, h, tile):
        for x in range(0, w, tile):
            y0, x0 = max(0, y - pad), max(0, x - pad)
            y1, x1 = min(h, y + tile + pad), min(w, x + tile + pad)
            r = s.run(None, {"input": a[:, :, y0:y1, x0:x1]})[0]
            oy, ox = (y - y0) * 4, (x - x0) * 4
            th, tw = min(tile, h - y) * 4, min(tile, w - x) * 4
            out[:, :, y * 4:y * 4 + th, x * 4:x * 4 + tw] = r[:, :, oy:oy + th, ox:ox + tw]
    res = Image.fromarray((np.clip(out[0].transpose(1, 2, 0), 0, 1) * 255).round().astype(np.uint8))
    if scale == 2:
        res = res.resize((w * 2, h * 2), Image.LANCZOS)
    return res


@app.get("/health")
def health():
    ready = {n: (models.MODEL_DIR / n).exists() for n in models.MODELS}
    if not all(ready.values()):
        raise HTTPException(503, "Modelos no disponibles")
    return {"status": "ok", "models": ready, "onnxruntime": ort.__version__, "time": int(time.time())}


@app.post("/v1/remove-background")
async def api_remove(request: Request, image: UploadFile = File(...)):
    authorize(request)
    img = await read_image(image)
    if SLOTS.locked():
        raise HTTPException(503, "Ocupado")
    async with SLOTS:
        return png(await asyncio.to_thread(remove_background, img))


@app.post("/v1/upscale")
async def api_upscale(request: Request, scale: int = 2, image: UploadFile = File(...)):
    authorize(request)
    if scale not in (2, 4):
        raise HTTPException(422, "scale debe ser 2 o 4")
    img = await read_image(image)
    if SLOTS.locked():
        raise HTTPException(503, "Ocupado")
    async with SLOTS:
        return png(await asyncio.to_thread(upscale, img, scale))
