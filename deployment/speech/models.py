"""Pinned voices and transcription model, downloaded once into the models volume and verified."""
import hashlib
import json
import os
import urllib.request

ROOT = os.environ.get("MODELS_DIR", "/models")
PIPER = "https://huggingface.co/rhasspy/piper-voices/resolve/v1.0.0/"
# voice id -> (language, path, onnx sha256, dataset licence, speaker id, gender). Only voices whose
# training data allows commercial use. DEFAULT_VOICE keeps the previous one voice per language.
VOICES = {
    "ca-ona": ("ca", "ca/ca_ES/upc_ona/medium/ca_ES-upc_ona-medium", "fdb652db8c11a4475527346cf3241cb064d1ba393cf370f3f2ec09a872d118fd", "CC BY-SA 3.0 ES (FestCat, UPC)", None, "F"),
    "ca-pau": ("ca", "ca/ca_ES/upc_pau/x_low/ca_ES-upc_pau-x_low", "c936a1a78b0a795af3c2422a0f2edb26303c389ff961616902ba12e26b489071", "CC BY-SA 3.0 ES (FestCat, UPC)", None, "M"),
    "es-dave": ("es", "es/es_ES/davefx/medium/es_ES-davefx-medium", "6658b03b1a6c316ee4c265a9896abc1393353c2d9e1bca7d66c2c442e222a917", "CC0", None, "M"),
    "es-sharvard-f": ("es", "es/es_ES/sharvard/medium/es_ES-sharvard-medium", "40febfb1679c69a4505ff311dc136e121e3419a13a290ef264fdf43ddedd0fb1", "CC BY 3.0 (Sharvard, Univ. of Edinburgh)", 1, "F"),
    "en-lj": ("en", "en/en_US/ljspeech/medium/en_US-ljspeech-medium", "6f52a751e2349abe7a76735eb09dc1875298c77ea2342ffd2fef79ff81b87f22", "Public domain (LJ Speech)", None, "F"),
    "en-joe": ("en", "en/en_US/joe/medium/en_US-joe-medium", "58afce0321b8d9c46d7cdf9c16500cc55a793b4220212dba6b70fb788b3baf06", "CC0", None, "M"),
}
DEFAULT_VOICE = {"ca": "ca-ona", "es": "es-dave", "en": "en-lj"}
LANGUAGES = sorted(DEFAULT_VOICE)
WHISPER = {"small": ("Systran/faster-whisper-small", "536b0662742c02347bc0e980a01041f333bce120"),
           "base": ("Systran/faster-whisper-base", "ebe41f70d5b6dfa9166e2c581c45c9c0cfc57b66")}


def sha256(path):
    h = hashlib.sha256()
    with open(path, "rb") as f:
        for block in iter(lambda: f.read(1 << 20), b""):
            h.update(block)
    return h.hexdigest()


def voice_files(voice):
    voice = DEFAULT_VOICE.get(voice, voice)
    path, digest = VOICES[voice][1], VOICES[voice][2]
    base = os.path.join(ROOT, "piper", os.path.basename(path))
    return base + ".onnx", base + ".onnx.json", digest


def fetch_voice(voice):
    voice = DEFAULT_VOICE.get(voice, voice)
    onnx, cfg, digest = voice_files(voice)
    os.makedirs(os.path.dirname(onnx), exist_ok=True)
    if not (os.path.isfile(onnx) and sha256(onnx) == digest):
        tmp = onnx + ".part"
        urllib.request.urlretrieve(PIPER + VOICES[voice][1] + ".onnx", tmp)
        if sha256(tmp) != digest:
            os.unlink(tmp)
            raise SystemExit(f"checksum mismatch for voice {voice}")
        os.replace(tmp, onnx)
    # Reinstall missing or corrupt configs atomically. A partially downloaded JSON
    # must never cause all subsequent inference attempts to fail.
    def valid_config(path):
        try:
            with open(path, encoding="utf-8") as f:
                data = json.load(f)
            return isinstance(data, dict) and isinstance(data.get("audio"), dict) and isinstance(data["audio"].get("sample_rate"), int) and 8000 <= data["audio"]["sample_rate"] <= 48000
        except (OSError, ValueError, TypeError):
            return False
    if not valid_config(cfg):
        tmp = cfg + ".part"
        try:
            urllib.request.urlretrieve(PIPER + VOICES[voice][1] + ".onnx.json", tmp)
            if not valid_config(tmp):
                raise RuntimeError("invalid voice configuration")
            os.replace(tmp, cfg)
        finally:
            if os.path.exists(tmp):
                os.unlink(tmp)


def fetch_whisper(size):
    from huggingface_hub import snapshot_download
    repo, rev = WHISPER[size]
    return snapshot_download(repo, revision=rev, local_dir=os.path.join(ROOT, "whisper-" + size))


if __name__ == "__main__":
    for voice in VOICES:
        fetch_voice(voice)
    fetch_whisper(os.environ.get("WHISPER_MODEL", "small"))
    print("models ready")
