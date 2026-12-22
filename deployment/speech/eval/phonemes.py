"""Recognise the phonemes actually spoken in WAV files (espeak IPA), to check vowel quality and
consonants instead of only word error rate. Usage: phonemes.py file.wav [...] -> TSV file<TAB>phonemes."""
import sys
import numpy as np
import soundfile as sf
import torch
from transformers import AutoModelForCTC, Wav2Vec2FeatureExtractor
import json, os
from huggingface_hub import hf_hub_download

MODEL = "facebook/wav2vec2-xlsr-53-espeak-cv-ft"
REV = os.environ.get("PHONEME_MODEL_REV", "main")
model = AutoModelForCTC.from_pretrained(MODEL, revision=REV).eval()
fe = Wav2Vec2FeatureExtractor.from_pretrained(MODEL, revision=REV)
vocab = json.load(open(hf_hub_download(MODEL, "vocab.json", revision=REV)))
ids = {i: t for t, i in vocab.items()}
pad = vocab.get("<pad>", 0)


def resample(x, sr, to=16000):
    if sr == to:
        return x
    n = int(round(len(x) * to / sr))
    return np.interp(np.linspace(0, len(x) - 1, n), np.arange(len(x)), x).astype(np.float32)


for path in sys.argv[1:]:
    x, sr = sf.read(path, dtype="float32")
    if x.ndim > 1:
        x = x.mean(axis=1)
    x = resample(x, sr)
    inp = fe(x, sampling_rate=16000, return_tensors="pt")
    with torch.no_grad():
        pred = model(inp.input_values).logits.argmax(-1)[0].tolist()
    out, prev = [], None
    for p in pred:
        if p != prev and p != pad and not ids.get(p, "").startswith("<"):
            out.append(ids[p])
        prev = p
    print(f"{os.path.basename(path)}\t{' '.join(out)}", flush=True)
