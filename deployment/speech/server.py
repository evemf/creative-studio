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
import wave

import numpy as np

from fastapi import FastAPI, File, Form, Header, HTTPException, UploadFile
from pydantic import BaseModel

import models
import catalan_pronunciation
import voice_profiles
from voice_quality import RepairBudget, repair
from speech_slots import SpeechSlots

TOKEN = os.environ.get("SPEECH_TOKEN", "")
SLOTS = SpeechSlots(int(os.environ.get("SPEECH_SLOTS", "1")), max_waiters=4)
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


def voice(voice_id):
    if voice_id not in _voices:
        from piper import PiperVoice
        onnx, cfg, digest = models.voice_files(voice_id)
        if not os.path.isfile(onnx) or not os.path.isfile(cfg):
            raise HTTPException(503, "voice model missing")
        if models.sha256(onnx) != digest:
            raise HTTPException(503, "voice model integrity failure")
        try:
            _voices[voice_id] = PiperVoice.load(onnx, config_path=cfg)
        except Exception:
            raise HTTPException(503, "voice model load failure") from None
    return _voices[voice_id]


_matxa = None


def matxa():
    global _matxa
    if _matxa is None:
        import onnxruntime
        path = models.matxa_path()
        if not os.path.isfile(path):
            raise HTTPException(503, "voice model missing")
        if models.sha256(path) != models.MATXA["sha256"]:
            raise HTTPException(503, "voice model integrity failure")
        opts = onnxruntime.SessionOptions()
        opts.intra_op_num_threads = int(os.environ.get("MATXA_THREADS", "4"))
        try:
            _matxa = onnxruntime.InferenceSession(path, sess_options=opts, providers=["CPUExecutionProvider"])
        except Exception:
            raise HTTPException(503, "voice model load failure") from None
    return _matxa


def uses_matxa(voice_id):
    return models.catalan_engine(voice_id) == "matxa"


def profile_name(voice_id):
    """Reported synthesis profile: evidence measured with another engine must not carry over."""
    return "matxa-v2" if uses_matxa(voice_id) else voice_profiles.profile_for(voice_id).name


def matxa_pcm(voice_id, sentence, speed):
    import numpy as np
    import matxa_text
    ids = matxa_text.to_ids(sentence)
    if len(ids) < 3:
        return b""
    x = np.array(ids, dtype=np.int64)[None]
    wav = matxa().run(None, {"x": x, "x_lengths": np.array([x.shape[-1]], dtype=np.int64),
                             "scales": np.array([0.667, 1.0 / speed], dtype=np.float32),
                             "spks": np.array([models.MATXA["speakers"][voice_id]], dtype=np.int64)})[1]
    wav = np.asarray(wav, dtype=np.float32).reshape(-1)
    if not wav.size or not np.isfinite(wav).all():
        raise HTTPException(502, "invalid neural voice waveform")
    # Remove DC bias and soften only the waveform edges to avoid clicks at joins.
    wav = wav - np.mean(wav, dtype=np.float64)
    fade = min(120, wav.size // 2)
    if fade:
        ramp = np.linspace(0.0, 1.0, fade, dtype=np.float32)
        wav[:fade] *= ramp
        wav[-fade:] *= ramp[::-1]
    peak = float(np.max(np.abs(wav))) if wav.size else 0.0
    if peak < 1e-5:
        raise HTTPException(502, "silent neural voice waveform")
    if peak > 0.98:
        wav = wav * (0.98 / peak)
    return (wav * 32767).astype("<i2").tobytes()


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
            # Prefer a complete clause over an arbitrary mid-phrase cut.
            # Never split a word merely to reach the preferred segment length.
            boundaries = [m.end() for m in re.finditer(r"[,;:—]\s+", p[:220]) if m.end() >= 100]
            cut = boundaries[-1] if boundaries else p.rfind(" ", 0, 220)
            if cut <= 0:
                # Bound pathological unbroken input (URLs, identifiers) as well.
                cut = 220
            out.append(p[:cut].strip())
            p = p[cut:].strip()
        if p:
            out.append(p)
    return out


class TtsRequest(BaseModel):
    text: str
    language: str
    speed: float = 1.0
    voice: str | None = None
    quality_check: bool = True


@app.get("/health")
def health():
    missing = [v for v in models.VOICES if not all(os.path.isfile(p) for p in models.voice_files(v)[:2])]
    if any(uses_matxa(v) for v in models.MATXA["speakers"]) and not os.path.isfile(models.matxa_path()):
        missing += sorted(v for v in models.MATXA["speakers"] if uses_matxa(v))
    wdir = os.path.join(models.ROOT, "whisper-" + os.environ.get("WHISPER_MODEL", "small"))
    if missing or not os.path.isdir(wdir):
        raise HTTPException(503, {"missing_voices": missing, "whisper": os.path.isdir(wdir)})
    return {"ok": True, "voices": {k: {"language": v[0], "licence": v[3], "gender": v[5], "synthesis_profile": profile_name(k), "engine": "matxa-v2" if uses_matxa(k) else "piper"} for k, v in models.VOICES.items()}, "defaults": models.DEFAULT_VOICE, "whisper": os.environ.get("WHISPER_MODEL", "small"), "audio_protocol": "piper-pcm-v2", "quality_check": "local-unprompted-asr-v1"}


def recognize_pcm(pcm, rate, language):
    """Unprompted, local verification of a candidate waveform at Whisper's rate."""
    import numpy as np
    # FFmpeg uses raw stdin/stdout only; no files, network or user-controlled arguments.
    result = subprocess.run(["ffmpeg", "-nostdin", "-v", "error", "-f", "s16le", "-ar", str(rate),
                             "-ac", "1", "-i", "pipe:0", "-ar", "16000", "-f", "s16le", "pipe:1"],
                            input=pcm, capture_output=True, check=True, timeout=8)
    samples = np.frombuffer(result.stdout, dtype="<i2").astype(np.float32) / 32768.0
    if len(samples) == 0:
        raise ValueError("empty verification audio")
    segs, _ = whisper().transcribe(samples, language=language, vad_filter=False,
                                  condition_on_previous_text=False, beam_size=3)
    return " ".join(s.text.strip() for s in segs)


@app.post("/tts")
def tts(req: TtsRequest, authorization: str | None = Header(default=None), x_studio_speech_wait: str | None = Header(default=None)):
    auth(authorization)
    text = req.text.strip()
    if req.language not in models.DEFAULT_VOICE:
        raise HTTPException(422, "language not supported")
    voice_id = req.voice or models.DEFAULT_VOICE[req.language]
    if voice_id not in models.VOICES or models.VOICES[voice_id][0] != req.language:
        raise HTTPException(422, "voice not available for this language")
    if not text or len(text) > MAX_TEXT or CONTROL.search(text):
        raise HTTPException(422, "text length out of range")
    if not 0.7 <= req.speed <= 1.4:
        raise HTTPException(422, "speed out of range")
    if not SLOTS.acquire(wait_seconds=45 if x_studio_speech_wait == '1' else 0):
        raise HTTPException(503, "busy")
    try:
        engine = "matxa-v2" if uses_matxa(voice_id) else "piper"
        if engine == "matxa-v2":
            rate, profile = models.MATXA["sample_rate"], voice_profiles.BASELINE
            synth = lambda sentence: matxa_pcm(voice_id, sentence, req.speed)
        else:
            from piper import SynthesisConfig
            v = voice(voice_id)
            profile = voice_profiles.profile_for(voice_id)
            cfg = SynthesisConfig(**voice_profiles.synthesis_options(voice_id, req.speed, models.VOICES[voice_id][4]))
            rate = v.config.sample_rate
            synth = lambda sentence: b"".join(c.audio_int16_bytes for c in v.synthesize(voice_profiles.spoken_text(sentence, profile), syn_config=cfg))
        pcm, segments, t = bytearray(), [], 0.0
        budget = RepairBudget.for_text(text, (req.language == "ca" or voice_id in voice_profiles.ADAPTIVE_VOICES) and req.quality_check)
        for sentence in sentences(text):
            # Audio reads the pronunciation-corrected text; segments and the ASR reference keep the original.
            spoken = catalan_pronunciation.respell(sentence) if req.language == "ca" else sentence
            attempts = 0
            def synthesize():
                nonlocal attempts
                current = attempts
                attempts += 1
                if current and engine == "piper" and voice_id in voice_profiles.ADAPTIVE_VOICES:
                    alt = SynthesisConfig(**voice_profiles.repair_options(voice_id, req.speed, models.VOICES[voice_id][4], current))
                    return b"".join(c.audio_int16_bytes for c in v.synthesize(voice_profiles.spoken_text(spoken, profile), syn_config=alt))
                return synth(spoken)
            chunk = synthesize()
            if not chunk or len(chunk) % 2 or not any(chunk):
                raise HTTPException(502, "empty voice output")
            chunk = repair(sentence, chunk, rate, synthesize, lambda pcm, sr: recognize_pcm(pcm, sr, req.language), budget, req.language)
            seconds = len(chunk) / 2 / rate
            segments.append({"text": sentence, "start": round(t, 3), "end": round(t + seconds, 3)})
            # Preserve shorter clause breaks and longer sentence boundaries.
            # Keep subtitle timestamps tied to actual PCM, not estimated reading time.
            ending = sentence.rstrip(" \"'”’»)]")
            pause_seconds = 0.18
            if req.language == "ca":
                pause_seconds = 0.12 if ending.endswith((";", ":")) else (0.28 if ending.endswith((".", "!", "?", "…")) else 0.08)
                pause_seconds /= req.speed
            # Account for silence already generated by the model, rather than stacking pauses.
            target_pause = int(rate * pause_seconds)
            tail = np.frombuffer(chunk, dtype="<i2")[-target_pause:] if target_pause else []
            trailing = 0
            for sample in reversed(tail):
                if abs(int(sample)) > 96:
                    break
                trailing += 1
            # Subtitle end excludes the measured quiet tail; audio remains untouched.
            segments[-1]["end"] = round(t + max(0.0, seconds - trailing / rate), 3)
            pause = b"\x00\x00" * max(0, target_pause - trailing)
            pcm += chunk + pause
            t += seconds + len(pause) / 2 / rate
        buf = io.BytesIO()
        with wave.open(buf, "wb") as w:
            w.setnchannels(1)
            w.setsampwidth(2)
            w.setframerate(rate)
            w.writeframes(bytes(pcm))
        return {"audio_b64": base64.b64encode(buf.getvalue()).decode(), "sample_rate": rate, "duration": round(len(pcm) / 2 / rate, 3),
                "segments": segments, "voice": voice_id, "engine": engine,
                "model": models.MATXA["file"] if engine == "matxa-v2" else os.path.basename(models.VOICES[voice_id][1]),
                "licence": models.MATXA["licence"] if engine == "matxa-v2" else models.VOICES[voice_id][3],
                "synthesis_profile": profile_name(voice_id), "audio_protocol": "piper-pcm-v2", "quality_check": budget.report()}
    finally:
        SLOTS.release()


@app.post("/transcribe")
def transcribe(file: UploadFile = File(...), language: str | None = Form(default=None), authorization: str | None = Header(default=None), x_studio_speech_wait: str | None = Header(default=None)):
    auth(authorization)
    if language is not None and language not in ("ca", "es", "en"):
        raise HTTPException(422, "language not supported")
    if not SLOTS.acquire(wait_seconds=45 if x_studio_speech_wait == '1' else 0):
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
                subprocess.run(["ffmpeg", "-nostdin", "-loglevel", "error", "-y", "-protocol_whitelist", "file,pipe", "-i", raw, "-t", "900", "-vn", "-ac", "1", "-ar", "16000", wav], check=True, timeout=300)
            except subprocess.CalledProcessError:
                raise HTTPException(422, "no decodable audio")
            import numpy as np
            with wave.open(wav, "rb") as w:
                samples = np.frombuffer(w.readframes(w.getnframes()), dtype=np.int16).astype(np.float32) / 32768.0
            # Decoded by ffmpeg above: PyAV is not involved (its API changes across versions).
            short_clip = len(samples) <= 30 * 16000
            # A silent recording must not produce invented subtitle text.
            if not len(samples) or float(np.max(np.abs(samples))) < 0.001:
                return {"language": language or "", "duration": round(len(samples)/16000, 3), "segments": []}
            # Short independent utterances can lose quiet syllables under VAD;
            # preserve the complete waveform. Long recordings retain VAD.
            segs, info = whisper().transcribe(samples, language=language, vad_filter=not short_clip, condition_on_previous_text=not short_clip and language != 'ca', word_timestamps=True, beam_size=5)
            out = [{"start": round(s.start, 3), "end": round(s.end, 3), "text": s.text.strip(),
                    "words": [{"start": round(w.start, 3), "end": round(w.end, 3), "word": w.word} for w in (s.words or [])]} for s in segs]
            return {"language": info.language, "duration": round(info.duration, 3), "segments": out}
    finally:
        SLOTS.release()
