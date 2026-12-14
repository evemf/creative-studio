"""Eveliax image worker: background removal (IS-Net) and upscaling (Real-ESRGAN).

Runs on CPU (Hugging Face Space "CPU basic", free) or any Docker host.
  GET  /health                       -> status, models, versions (no auth)
  POST /v1/remove-background         -> PNG with alpha       (Bearer token)
  POST /v1/upscale?scale=2|4         -> PNG                  (Bearer token)
  POST /v1/face-identity             -> JSON similarity      (Bearer token)
Requests are processed one at a time per CPU slot (WORKER_CONCURRENCY); a busy
worker answers 503 so the platform retries later instead of piling up memory.
"""
import asyncio
import hmac
import io
import os
import time

import cv2
import numpy as np
import onnxruntime as ort
from typing import List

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
        if img.width * img.height > MAX_PIXELS or getattr(img, "n_frames", 1) != 1:
            raise HTTPException(413, "Imagen demasiado grande o animada")
        img = ImageOps.exif_transpose(img)
        img.load()
    except HTTPException:
        raise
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


def retouch(img: Image.Image) -> Image.Image:
    """Bounded photographic correction: luminance-only local contrast, gentle
    sharpening, and unchanged alpha. No generative changes or face alteration."""
    src = img.convert("RGBA")
    if max(src.size) > 2048:
        src.thumbnail((2048, 2048), Image.LANCZOS)
    rgba = np.asarray(src)
    rgb = np.ascontiguousarray(rgba[:, :, :3])
    lab = cv2.cvtColor(rgb, cv2.COLOR_RGB2LAB)
    lum = lab[:, :, 0]
    # Avoid exaggerating flat fields or noise. Blend instead of replacing L.
    if float(lum.std()) >= 8.0 and min(lum.shape) >= 32:
        equalized = cv2.createCLAHE(clipLimit=1.5, tileGridSize=(8, 8)).apply(lum)
        lum = cv2.addWeighted(lum, 0.75, equalized, 0.25, 0)
        smooth = cv2.GaussianBlur(lum, (0, 0), 0.9)
        lab[:, :, 0] = cv2.addWeighted(lum, 1.12, smooth, -0.12, 0)
        rgb = cv2.cvtColor(lab, cv2.COLOR_LAB2RGB)
    return Image.fromarray(np.dstack((rgb, rgba[:, :, 3])), "RGBA")


@app.post("/v1/retouch")
async def api_retouch(request: Request, image: UploadFile = File(...)):
    authorize(request)
    if SLOTS.locked():
        raise HTTPException(503, "Ocupado")
    async with SLOTS:
        img = await read_image(image)
        return png(await asyncio.to_thread(retouch, img))


@app.get("/health")
def health():
    ready = {n: (models.MODEL_DIR / n).exists() for n in models.MODELS}
    if not all(ready.values()):
        raise HTTPException(503, "Modelos no disponibles")
    return {"status": "ok", "models": ready, "onnxruntime": ort.__version__, "operations": ["remove_bg", "upscale", "retouch", "face_identity"], "time": int(time.time())}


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


# ---------------------------------------------------------------- identity consistency
# SFace cosine similarity between L2-normalised embeddings of aligned 112x112 faces.
# 0.363 is the threshold published with the model (OpenCV Zoo) for "same identity"
# on real photographs. It is not calibrated for illustrations or stylised avatars.
FACE_COSINE_THRESHOLD = 0.363
FACE_MAX_SIDE = 1280
_face: dict = {}


def face_models():
    if not _face:
        cv2.setNumThreads(int(os.environ.get("THREADS", "2")))
        _face["det"] = cv2.FaceDetectorYN.create(str(models.fetch("face_detection_yunet_2023mar.onnx")), "", (320, 320), 0.8, 0.3, 50)
        _face["rec"] = cv2.FaceRecognizerSF.create(str(models.fetch("face_recognition_sface_2021dec.onnx")), "")
    return _face["det"], _face["rec"]


def faces_of(img: Image.Image):
    """Detected faces (largest first) with their SFace embedding."""
    rgb = img.convert("RGB")
    if max(rgb.size) > FACE_MAX_SIDE:
        rgb.thumbnail((FACE_MAX_SIDE, FACE_MAX_SIDE), Image.LANCZOS)
    bgr = np.ascontiguousarray(np.asarray(rgb)[:, :, ::-1])
    det, rec = face_models()
    det.setInputSize((bgr.shape[1], bgr.shape[0]))
    _, found = det.detect(bgr)
    out = []
    for f in (found if found is not None else []):
        feat = rec.feature(rec.alignCrop(bgr, f))
        out.append({"box": [int(round(v)) for v in f[:4]], "score": round(float(f[14]), 3), "area": float(f[2] * f[3]), "feature": feat})
    out.sort(key=lambda x: -x["area"])
    return out


def face_identity(refs: List[Image.Image], candidate: Image.Image) -> dict:
    _, rec = face_models()
    per_ref = []
    ref_feats = []
    for r in refs:
        fs = faces_of(r)
        per_ref.append({"faces": len(fs)})
        if fs:
            ref_feats.append(fs[0]["feature"])   # a reference portrait shows one main face: the largest
    if not ref_feats:
        raise HTTPException(422, "Ninguna referencia contiene una cara detectable")
    cand = faces_of(candidate)
    best = None
    for i, c in enumerate(cand):
        sims = [float(rec.match(c["feature"], f, cv2.FaceRecognizerSF_FR_COSINE)) for f in ref_feats]
        item = {"face": i, "box": c["box"], "detector_score": c["score"], "cosine_max": round(max(sims), 4), "cosine_mean": round(sum(sims) / len(sims), 4)}
        if best is None or item["cosine_mean"] > best["cosine_mean"]:
            best = item
    return {"model": "YuNet 2023mar + SFace 2021dec (OpenCV Zoo)", "metric": "cosine", "threshold": FACE_COSINE_THRESHOLD,
            "references": per_ref, "references_used": len(ref_feats), "candidate_faces": len(cand), "best": best,
            "match": bool(best and best["cosine_mean"] >= FACE_COSINE_THRESHOLD)}


@app.post("/v1/face-identity")
async def api_face_identity(request: Request, candidate: UploadFile = File(...), references: List[UploadFile] = File(...)):
    authorize(request)
    if not 1 <= len(references) <= 4:
        raise HTTPException(422, "Entre 1 y 4 referencias")
    refs = [await read_image(r) for r in references]
    cand = await read_image(candidate)
    if SLOTS.locked():
        raise HTTPException(503, "Ocupado")
    async with SLOTS:
        return await asyncio.to_thread(face_identity, refs, cand)
