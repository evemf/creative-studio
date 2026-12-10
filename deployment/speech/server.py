"""Creative Studio speech service (CPU): Piper TTS for ca/es/en and faster-whisper transcription.

POST /tts         {"text","language","speed"?}        -> {"audio_b64" (WAV), "sample_rate", "duration", "segments":[{text,start,end}], "voice", "licence"}
POST /transcribe  multipart file + language?           -> {"language","duration","segments":[{start,end,text,words:[{start,end,word}]}]}
GET  /health                                           -> 200 only when every voice and the whisper model are present
Bearer token (>= 32 chars, constant-time compare). One job per worker slot: busy -> 503.
Each sentence is synthesised separately, so the returned segments are exact subtitle timings.
"""
import base64
import hmac
import io
import os
import re
import subprocess
import tempfile
import threading
import wave

from fastapi import FastAPI, File, Form, Header, HTTPException, UploadFile
from pydantic import BaseModel

import models

TOKEN = os.environ.get("SPEECH_TOKEN", "")
SLOTS = threading.BoundedSemaphore(int(os.environ.get("SPEECH_SLOTS", "1")))
MAX_TEXT = 5000
MAX_UPLOAD = 100 * 1024 * 1024
CONTROL = re.compile(r"[\x00-\x08\x0b\x0c\x0e-\x1f\x7f]")
app = FastAPI(title="Creative Studio speech", docs_url=None, redoc_url=None, openapi_url=None)
_voices = {}
_whisper = None


def auth(header):
    if len(TOKEN) < 32:
        raise HTTPException(503, "service token not configured")
    if not header or not hmac.compare_digest(header, "Bearer " + TOKEN):
        raise HTTPException(401, "unauthorized")


def voice(lang):
    if lang not in _voices:
        from piper import PiperVoice
        onnx, cfg, _ = models.voice_files(lang)
        if not os.path.isfile(onnx):
            raise HTTPException(503, f"voice {lang} not installed")
        _voices[lang] = PiperVoice.load(onnx, config_path=cfg)
    return _voices[lang]


def whisper():
    global _whisper
    if _whisper is None:
        from faster_whisper import WhisperModel
        path = os.path.join(models.ROOT, "whisper-" + os.environ.get("WHISPER_MODEL", "small"))
        if not os.path.isdir(path):
            raise HTTPException(503, "whisper model not installed")
        _whisper = WhisperModel(path, device="cpu", compute_type="int8", cpu_threads=int(os.environ.get("WHISPER_THREADS", "4")))
    return _whisper


def sentences(text):
    parts = [p.strip() for p in re.split(r"(?<=[.!?…;:])\s+", text.strip()) if p.strip()]
    out = []
    for p in parts:
        while len(p) > 220:
            cut = p.rfind(" ", 0, 220)
            cut = cut if cut > 60 else 220
            out.append(p[:cut].strip())
            p = p[cut:].strip()
        out.append(p)
    return out


class TtsRequest(BaseModel):
    text: str
    language: str
    speed: float = 1.0


@app.get("/health")
def health():
    missing = [lang for lang in models.VOICES if not os.path.isfile(models.voice_files(lang)[0])]
    wdir = os.path.join(models.ROOT, "whisper-" + os.environ.get("WHISPER_MODEL", "small"))
    if missing or not os.path.isdir(wdir):
        raise HTTPException(503, {"missing_voices": missing, "whisper": os.path.isdir(wdir)})
    return {"ok": True, "voices": {k: v[2] for k, v in models.VOICES.items()}, "whisper": os.environ.get("WHISPER_MODEL", "small")}


@app.post("/tts")
def tts(req: TtsRequest, authorization: str | None = Header(default=None)):
    auth(authorization)
    text = req.text.strip()
    if req.language not in models.VOICES:
        raise HTTPException(422, "language not supported")
    if not text or len(text) > MAX_TEXT or CONTROL.search(text):
        raise HTTPException(422, "text length out of range")
    if not 0.7 <= req.speed <= 1.4:
        raise HTTPException(422, "speed out of range")
    if not SLOTS.acquire(blocking=False):
        raise HTTPException(503, "busy")
    try:
        from piper import SynthesisConfig
        v = voice(req.language)
        cfg = SynthesisConfig(length_scale=1.0 / req.speed)
        rate = v.config.sample_rate
        pause = b"\x00\x00" * int(rate * 0.18)
        pcm, segments, t = bytearray(), [], 0.0
        for sentence in sentences(text):
            chunk = b"".join(c.audio_int16_bytes for c in v.synthesize(sentence, syn_config=cfg))
            seconds = len(chunk) / 2 / rate
            segments.append({"text": sentence, "start": round(t, 3), "end": round(t + seconds, 3)})
            pcm += chunk + pause
            t += seconds + len(pause) / 2 / rate
        buf = io.BytesIO()
        with wave.open(buf, "wb") as w:
            w.setnchannels(1)
            w.setsampwidth(2)
            w.setframerate(rate)
            w.writeframes(bytes(pcm))
        return {"audio_b64": base64.b64encode(buf.getvalue()).decode(), "sample_rate": rate, "duration": round(len(pcm) / 2 / rate, 3),
                "segments": segments, "voice": os.path.basename(models.VOICES[req.language][0]), "licence": models.VOICES[req.language][2]}
    finally:
        SLOTS.release()


@app.post("/transcribe")
def transcribe(file: UploadFile = File(...), language: str | None = Form(default=None), authorization: str | None = Header(default=None)):
    auth(authorization)
    if language is not None and language not in ("ca", "es", "en"):
        raise HTTPException(422, "language not supported")
    if not SLOTS.acquire(blocking=False):
        raise HTTPException(503, "busy")
    try:
        with tempfile.TemporaryDirectory() as tmp:
            raw = os.path.join(tmp, "in")
            size = 0
            with open(raw, "wb") as f:
                while block := file.file.read(1 << 20):
                    size += len(block)
                    if size > MAX_UPLOAD:
                        raise HTTPException(413, "file too large")
                    f.write(block)
            wav = os.path.join(tmp, "in.wav")
            try:
                subprocess.run(["ffmpeg", "-nostdin", "-loglevel", "error", "-y", "-i", raw, "-t", "900", "-vn", "-ac", "1", "-ar", "16000", wav], check=True, timeout=300)
            except subprocess.CalledProcessError:
                raise HTTPException(422, "no decodable audio")
            import numpy as np
            with wave.open(wav, "rb") as w:
                samples = np.frombuffer(w.readframes(w.getnframes()), dtype=np.int16).astype(np.float32) / 32768.0
            # Decoded by ffmpeg above: PyAV is not involved (its API changes across versions).
            segs, info = whisper().transcribe(samples, language=language, vad_filter=True, word_timestamps=True, beam_size=5)
            out = [{"start": round(s.start, 3), "end": round(s.end, 3), "text": s.text.strip(),
                    "words": [{"start": round(w.start, 3), "end": round(w.end, 3), "word": w.word} for w in (s.words or [])]} for s in segs]
            return {"language": info.language, "duration": round(info.duration, 3), "segments": out}
    finally:
        SLOTS.release()
