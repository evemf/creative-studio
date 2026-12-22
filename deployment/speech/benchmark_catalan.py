"""CPU-only A/B measurement using the actual /tts and /transcribe routes.

No customer data, no ASR prompt/hints, no provider calls, no auto-promotion.
Select a candidate on calibration only; compare it with baseline on the held-out
sentences in consecutive independent trials. Report strict and numeric-equivalent
WER plus RTF and every transcript. Listening remains necessary for naturalness.
"""
import argparse
import base64
import json
import os
import re
import time
import unicodedata
from pathlib import Path

os.environ.setdefault("SPEECH_TOKEN", "quality-test-only-" + "0" * 32)
# Piper synthesis profiles are what this benchmark tunes.
os.environ.setdefault("CATALAN_ENGINE", "piper")

from fastapi.testclient import TestClient
import server
from voice_profiles import ACTIVE, BASELINE, PROFILES
from voice_quality import tokens, edit_count

CALIBRATION = (
    "Bon dia. Avui aprendrem a fer pa de massa mare a casa.",
    "La Júlia i en Jordi treballen a Sabadell. Què en penseu?",
    "El taller comença a les vuit i dura dues hores.",
    "No és el mateix dir sí que dir si.",
    "A la plaça hi ha tres gots i quatre plats.",
    "En aquest vídeo veurem com funciona una pàgina web.",
    "La il·lusió de tornar a començar ens fa somriure.",
    "Gràcies per escoltar-nos. Fins la propera!",
)
# Never used to select a candidate. Original editorial and everyday sentences.
HOLDOUT = (
    "L’accessibilitat digital millora la vida de les persones.",
    "Demà a les nou, l’Anna presentarà els nous projectes de l’equip.",
    "Si t'agrada la nostra proposta, comparteix-la amb els teus amics.",
    "La Núria ha col·laborat amb nosaltres durant quatre setmanes.",
    "Aquesta pàgina s’adapta al mòbil i a l’ordinador.",
    "La comunicació és més clara quan respectem la diversitat.",
    "En Joan té dos llibres i la Mercè en té tres.",
    "Descobreix com podem protegir les teves dades personals.",
)
NUMERALS = {"0": ("zero",), "2": ("dos", "dues"), "3": ("tres",),
            "4": ("quatre",), "5": ("cinc",), "6": ("sis",), "7": ("set",),
            "8": ("vuit",), "9": ("nou",), "10": ("deu",)}


def words(text):
    return re.findall(r"[^\W_]+", unicodedata.normalize("NFC", text).lower(), re.UNICODE)


def edits(ref, heard, equivalent=False):
    if equivalent:
        a, b = tokens(ref, 'ca'), tokens(heard, 'ca')
        return edit_count(a, b), len(a)
    a, b = words(ref), words(heard)
    prev = list(range(len(b) + 1))
    for i, x in enumerate(a):
        row = [i + 1]
        for j, y in enumerate(b):
            equal = x == y or (equivalent and
                              (y in NUMERALS.get(x, ()) or x in NUMERALS.get(y, ())))
            row.append(min(prev[j + 1] + 1, row[j] + 1, prev[j] + int(not equal)))
        prev = row
    return prev[-1], len(a)


def measure(client, voice, profile, corpus, repeats):
    before = ACTIVE[voice]
    ACTIVE[voice] = profile
    samples = []
    try:
        for iteration in range(repeats):
            for text in corpus:
                t = time.monotonic()
                r = client.post("/tts", json={"text": text, "language": "ca", "voice": voice, "quality_check": False},
                                headers={"Authorization": "Bearer " + server.TOKEN})
                r.raise_for_status()
                result = r.json()
                elapsed = time.monotonic() - t
                assert result["voice"] == voice and result["synthesis_profile"] == profile
                assert " ".join(s["text"] for s in result["segments"]) == text
                audio = base64.b64decode(result["audio_b64"], validate=True)
                tr = client.post("/transcribe", data={"language": "ca"},
                                 files={"file": ("sample.wav", audio, "audio/wav")},
                                 headers={"Authorization": "Bearer " + server.TOKEN})
                tr.raise_for_status()
                heard = " ".join(s["text"] for s in tr.json()["segments"])
                e, n = edits(text, heard, True)
                raw, _ = edits(text, heard)
                samples.append({"repeat": iteration + 1, "reference": text, "heard": heard,
                                "edits": e, "raw_edits": raw, "words": n,
                                "duration": result["duration"], "synth": elapsed})
    finally:
        ACTIVE[voice] = before
    n = sum(s["words"] for s in samples)
    data = {"voice": voice, "profile": profile, "samples": samples,
            "wer": sum(s["edits"] for s in samples) / max(n, 1),
            "raw_wer": sum(s["raw_edits"] for s in samples) / max(n, 1),
            "rtf": sum(s["synth"] for s in samples) / sum(s["duration"] for s in samples)}
    print(f"{voice} {profile} WER={100*data['wer']:.2f}% raw={100*data['raw_wer']:.2f}% RTF={data['rtf']:.3f} n={n}", flush=True)
    return data


def main():
    parser = argparse.ArgumentParser()
    parser.add_argument("--out", type=Path, default=Path("/tmp/catalan-calibration.json"))
    args = parser.parse_args()
    client = TestClient(server.app)
    report = {}
    for voice in ACTIVE:
        print(f"=== {voice}: calibration ===", flush=True)
        scores = [measure(client, voice, profile, CALIBRATION, 1) for profile in PROFILES if profile == BASELINE.name or profile.startswith('catalan-')]
        # Baseline wins ties; use strict WER as the secondary, no ASR prompting.
        selected = min(scores, key=lambda a: (a["wer"], a["raw_wer"],
                                              a["profile"] != BASELINE.name))["profile"]
        print(f"=== {voice}: held-out, selected={selected} ===", flush=True)
        base = measure(client, voice, BASELINE.name, HOLDOUT, 2)
        candidate = base if selected == BASELINE.name else measure(client, voice, selected, HOLDOUT, 2)
        passed = selected != BASELINE.name and candidate["wer"] < base["wer"] and candidate["raw_wer"] <= base["raw_wer"]
        report[voice] = {"calibration": scores, "selected": selected,
                         "holdout_baseline": base, "holdout_candidate": candidate,
                         "recommended": selected if passed else BASELINE.name}
        print(f"RECOMMEND {voice} {report[voice]['recommended']}", flush=True)
    args.out.write_text(json.dumps(report, ensure_ascii=False, indent=2), encoding="utf-8")


if __name__ == "__main__":
    main()
