"""Pinned voices and transcription model, downloaded once into the models volume and verified."""
import hashlib
import json
import os
import urllib.request

ROOT = os.environ.get("MODELS_DIR", "/models")
PIPER = "https://huggingface.co/rhasspy/piper-voices/resolve/v1.0.0/"
# language -> (path, onnx sha256, dataset licence). Only voices whose training data allows commercial use.
VOICES = {
    "ca": ("ca/ca_ES/upc_ona/medium/ca_ES-upc_ona-medium", "fdb652db8c11a4475527346cf3241cb064d1ba393cf370f3f2ec09a872d118fd", "CC BY-SA 3.0 ES (FestCat, UPC)"),
    "es": ("es/es_ES/davefx/medium/es_ES-davefx-medium", "6658b03b1a6c316ee4c265a9896abc1393353c2d9e1bca7d66c2c442e222a917", "CC0"),
    "en": ("en/en_US/ljspeech/medium/en_US-ljspeech-medium", "6f52a751e2349abe7a76735eb09dc1875298c77ea2342ffd2fef79ff81b87f22", "Public domain (LJ Speech)"),
}
WHISPER = {"small": ("Systran/faster-whisper-small", "536b0662742c02347bc0e980a01041f333bce120"),
           "base": ("Systran/faster-whisper-base", "ebe41f70d5b6dfa9166e2c581c45c9c0cfc57b66")}


def sha256(path):
    h = hashlib.sha256()
    with open(path, "rb") as f:
        for block in iter(lambda: f.read(1 << 20), b""):
            h.update(block)
    return h.hexdigest()


def voice_files(lang):
    path, digest, _ = VOICES[lang]
    base = os.path.join(ROOT, "piper", os.path.basename(path))
    return base + ".onnx", base + ".onnx.json", digest


def fetch_voice(lang):
    onnx, cfg, digest = voice_files(lang)
    os.makedirs(os.path.dirname(onnx), exist_ok=True)
    if not (os.path.isfile(onnx) and sha256(onnx) == digest):
        tmp = onnx + ".part"
        urllib.request.urlretrieve(PIPER + VOICES[lang][0] + ".onnx", tmp)
        if sha256(tmp) != digest:
            os.unlink(tmp)
            raise SystemExit(f"checksum mismatch for {lang} voice")
        os.replace(tmp, onnx)
    if not os.path.isfile(cfg):
        urllib.request.urlretrieve(PIPER + VOICES[lang][0] + ".onnx.json", cfg)
        json.load(open(cfg))  # must be valid JSON


def fetch_whisper(size):
    from huggingface_hub import snapshot_download
    repo, rev = WHISPER[size]
    return snapshot_download(repo, revision=rev, local_dir=os.path.join(ROOT, "whisper-" + size))


if __name__ == "__main__":
    for lang in VOICES:
        fetch_voice(lang)
    fetch_whisper(os.environ.get("WHISPER_MODEL", "small"))
    print("models ready")
