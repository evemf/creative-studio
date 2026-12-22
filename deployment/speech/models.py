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


# Matxa-TTS v2 central (BSC-LT, GPL-3.0; FestCat + OpenSLR69 data, commercial use allowed).
# End-to-end ONNX (acoustic model + WaveNeXt vocoder, 22.05 kHz). The multiaccent v2 model is
# excluded: its licence forbids commercial use. Same FestCat speakers as the Piper voices.
MATXA = {
    "url": "https://huggingface.co/BSC-LT/matxa-tts-v2-ca-central-graphemes/resolve/c4d30164239fbf9525b1fdc2adb3af637d2fe275/matxa_v2_graphemes_10_steps_wavenext.onnx",
    "sha256": "38164ca12c0d4b1e8efc33494547442f81f2aa4ff437b0073144837e58cde47f",
    "file": "matxa_v2_graphemes_10_steps_wavenext.onnx",
    "licence": "GPL-3.0 (Matxa-TTS v2, BSC); data CC BY-SA (FestCat, OpenSLR69)",
    "sample_rate": 22050,
    "speakers": {"ca-ona": 5, "ca-pau": 39},
}


# Voices served by Matxa by default, chosen on measured A/B (2026-12-21, CPU, Whisper small, 160 words
# per voice, calibration + held-out): Pau 5.0 % WER with Matxa vs 15.6 % with Piper x_low -> Matxa.
# Ona 4.4 % vs 3.8 % (one word, within noise) -> stays on Piper until a repeated A/B favours Matxa.
# 2026-12-22, harder set with the reported problem words (projecte, resoldre, efecte, recepta...),
# 6 sentences x 4 runs = 228 words per voice, Whisper small, pronunciation respelling on:
# Ona Matxa 2.2 % vs Piper 11.4 % («resoldre» lost 0/8 vs 6/8) -> Ona moves to Matxa too.
MATXA_DEFAULT_VOICES = "ca-ona,ca-pau"


def catalan_engine(voice_id="ca-pau"):
    """matxa or piper for one Catalan voice. CATALAN_ENGINE=piper disables Matxa for all voices;
    MATXA_VOICES (comma list) overrides which voices use it."""
    if os.environ.get("CATALAN_ENGINE", "matxa") != "matxa" or voice_id not in MATXA["speakers"]:
        return "piper"
    chosen = {v.strip() for v in os.environ.get("MATXA_VOICES", MATXA_DEFAULT_VOICES).split(",") if v.strip()}
    return "matxa" if voice_id in chosen else "piper"


def matxa_path():
    return os.path.join(ROOT, "matxa", MATXA["file"])


def fetch_matxa():
    path = matxa_path()
    os.makedirs(os.path.dirname(path), exist_ok=True)
    if os.path.isfile(path) and sha256(path) == MATXA["sha256"]:
        return
    tmp = path + ".part"
    urllib.request.urlretrieve(MATXA["url"], tmp)
    if sha256(tmp) != MATXA["sha256"]:
        os.unlink(tmp)
        raise SystemExit("checksum mismatch for Matxa-TTS")
    os.replace(tmp, path)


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
    fetch_matxa()
    fetch_whisper(os.environ.get("WHISPER_MODEL", "small"))
    print("models ready")
