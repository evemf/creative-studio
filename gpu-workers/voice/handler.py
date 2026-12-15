"""RunPod Serverless worker for Creative Studio Voice Studio.

Engines
  kokoro      preset voices, Apache-2.0 weights (hexgrad/Kokoro-82M)
  chatterbox  zero-shot cloning from an authorized reference, MIT
              (ResembleAI Chatterbox Multilingual); outputs carry the PerTh watermark

Input  {"engine", "text", "language", "voice"?, "reference_audio_b64"?, "speed", "format": "mp3"|"wav"}
Output {"audio_b64", "format", "duration_s", "engine"}
Nothing is persisted on the worker: reference audio lives in a temp dir per job.
"""
import base64
import io
import os
import re
import subprocess
import tempfile

import numpy as np
import runpod
import soundfile as sf

MAX_CHARS = 5000
MAX_REF_BYTES = 10 * 1024 * 1024
EXPRESSIONS = {'natural': (0.5, 0.5), 'calm': (0.3, 0.65), 'warm': (0.55, 0.5), 'energetic': (0.75, 0.4), 'dramatic': (0.85, 0.35)}
KOKORO_LANG = {"es": "e", "en": "a", "fr": "f", "it": "i", "pt": "p"}
CHATTERBOX_LANGS = {"es","en","fr","it","pt","de","ar","da","el","fi","he","hi","ja","ko","ms","nl","no","pl","ru","sv","sw","tr","zh"}
VOICE_RE = re.compile(r"^[a-z]{2}_[a-z]{2,20}$")

_kokoro = {}
_chatterbox = None


def kokoro_pipeline(lang):
    from kokoro import KPipeline
    code = KOKORO_LANG[lang]
    if code not in _kokoro:
        _kokoro[code] = KPipeline(lang_code=code)
    return _kokoro[code]


def chatterbox_model():
    global _chatterbox
    if _chatterbox is None:
        from chatterbox.mtl_tts import ChatterboxMultilingualTTS
        _chatterbox = ChatterboxMultilingualTTS.from_pretrained(device="cuda")
    return _chatterbox


def chunks(text, limit=280):
    """Split on sentence boundaries so long scripts stay stable."""
    parts, cur = [], ""
    for sentence in re.split(r"(?<=[.!?¡¿;:])\s+", text.strip()):
        while len(sentence) > limit:
            cut = sentence.rfind(" ", 0, limit)
            cut = cut if cut > 40 else limit
            parts.append(sentence[:cut].strip())
            sentence = sentence[cut:].strip()
        if len(cur) + len(sentence) + 1 > limit and cur:
            parts.append(cur.strip())
            cur = sentence
        else:
            cur = (cur + " " + sentence).strip()
    if cur:
        parts.append(cur)
    return [p for p in parts if p]


def synth_kokoro(text, lang, voice, speed):
    if lang not in KOKORO_LANG:
        raise ValueError("language not supported by kokoro")
    if not VOICE_RE.match(voice or ""):
        raise ValueError("invalid voice")
    pipe = kokoro_pipeline(lang)
    audio = [np.asarray(a, dtype=np.float32) for _, _, a in pipe(text, voice=voice, speed=speed)]
    if not audio:
        raise RuntimeError("no audio produced")
    return np.concatenate(audio), 24000


def synth_chatterbox(text, lang, ref_b64, speed, tmp, expression='natural'):
    if lang not in CHATTERBOX_LANGS:
        raise ValueError("language not supported by chatterbox")
    ref = base64.b64decode(ref_b64 or "", validate=True)
    if not ref or len(ref) > MAX_REF_BYTES:
        raise ValueError("invalid reference audio")
    raw = os.path.join(tmp, "ref.bin")
    wav = os.path.join(tmp, "ref.wav")
    with open(raw, "wb") as f:
        f.write(ref)
    # Normalise any browser format (webm/m4a/ogg) to mono 24 kHz WAV, max 30 s.
    subprocess.run(["ffmpeg", "-nostdin", "-loglevel", "error", "-y", "-i", raw, "-t", "30", "-ac", "1", "-ar", "24000", wav], check=True, timeout=60)
    model = chatterbox_model()
    if expression not in EXPRESSIONS:
        raise ValueError('invalid expression')
    exaggeration, cfg_weight = EXPRESSIONS[expression]
    silence = np.zeros(int(model.sr * 0.25), dtype=np.float32)
    out = []
    for part in chunks(text):
        w = model.generate(part, language_id=lang, audio_prompt_path=wav, exaggeration=exaggeration, cfg_weight=cfg_weight)
        out.append(w.squeeze().detach().cpu().numpy().astype(np.float32))
        out.append(silence)
    audio = np.concatenate(out)
    return audio, model.sr


def encode(audio, sr, fmt, speed_filter, tmp):
    wav = os.path.join(tmp, "out.wav")
    sf.write(wav, audio, sr)
    target = os.path.join(tmp, "out." + fmt)
    cmd = ["ffmpeg", "-nostdin", "-loglevel", "error", "-y", "-i", wav]
    if speed_filter:
        cmd += ["-filter:a", speed_filter]
    cmd += ["-codec:a", "libmp3lame", "-q:a", "2"] if fmt == "mp3" else ["-codec:a", "pcm_s16le"]
    subprocess.run(cmd + [target], check=True, timeout=300)
    with open(target, "rb") as f:
        return f.read()


def handler(job):
    data = job.get("input") or {}
    engine = data.get("engine")
    text = str(data.get("text", "")).strip()
    lang = str(data.get("language", "es"))
    fmt = "wav" if data.get("format") == "wav" else "mp3"
    try:
        speed = float(data.get("speed", 1.0))
    except (TypeError, ValueError, OverflowError):
        return {"error": "invalid speed"}
    if not text or len(text) > MAX_CHARS:
        return {"error": "text length out of range"}
    if not 0.7 <= speed <= 1.3:
        return {"error": "speed out of range"}
    expression = data.get('expression', 'natural')
    if not isinstance(expression, str) or expression not in EXPRESSIONS or (engine != 'chatterbox' and expression != 'natural'):
        return {'error': 'invalid expression for engine'}
    with tempfile.TemporaryDirectory() as tmp:
        try:
            if engine == "kokoro":
                audio, sr = synth_kokoro(text, lang, data.get("voice"), speed)
                speed_filter = None  # applied natively
            elif engine == "chatterbox":
                audio, sr = synth_chatterbox(text, lang, data.get("reference_audio_b64"), speed, tmp, expression)
                speed_filter = None if abs(speed - 1.0) < 0.01 else f"atempo={speed:.2f}"
            else:
                return {"error": "unknown engine"}
            payload = encode(audio, sr, fmt, speed_filter, tmp)
        except (ValueError, subprocess.CalledProcessError) as e:
            return {"error": str(e)[:200]}
    return {"audio_b64": base64.b64encode(payload).decode(), "format": fmt,
            "duration_s": round(len(audio) / sr / (speed if speed_filter else 1.0), 2), "engine": engine}


if __name__ == "__main__":
    runpod.serverless.start({"handler": handler})
