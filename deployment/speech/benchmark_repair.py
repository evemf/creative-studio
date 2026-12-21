"""Generate real A/B examples of the original and checked speech path.
Uses synthetic text only. Same local ASR family as repair: not an independent
naturalness or speaker similarity test. Reports measured data, never a fake pass.
"""
import base64
import json
import os
import time
from pathlib import Path

os.environ.setdefault("SPEECH_TOKEN", "quality-probe-only-" + "0" * 32)
from fastapi.testclient import TestClient
import server
from benchmark_catalan import edits

OUT = Path('/out')
CORPUS = (
    "La Núria ha col·laborat amb nosaltres durant quatre setmanes.",
    "Dilluns a la tarda començarem una nova activitat al barri.",
    "En aquest vídeo descobrirem com cuidar millor el nostre entorn.",
)
client = TestClient(server.app)
headers = {"Authorization": "Bearer " + server.TOKEN}
report = {}
for voice in ('ca-ona', 'ca-pau'):
    report[voice] = {}
    for enabled in (False, True):
        label = 'repair' if enabled else 'original'
        samples = []
        for i, text in enumerate(CORPUS, 1):
            start = time.monotonic()
            result = client.post('/tts', headers=headers, json={'text': text, 'language': 'ca', 'voice': voice, 'quality_check': enabled})
            result.raise_for_status()
            data = result.json()
            elapsed = time.monotonic() - start
            assert data['voice'] == voice
            if enabled:
                assert data['quality_check']['checked_segments'] > 0, data['quality_check']
            audio = base64.b64decode(data['audio_b64'], validate=True)
            (OUT / f'{voice}-{label}-{i}.wav').write_bytes(audio)
            tr = client.post('/transcribe', headers=headers, data={'language': 'ca'}, files={'file': ('sample.wav',audio,'audio/wav')})
            tr.raise_for_status()
            heard = ' '.join(s['text'] for s in tr.json()['segments'])
            count, words = edits(text, heard, True)
            samples.append({'text':text,'heard':heard,'edits':count,'words':words,'synthesis_seconds': round(elapsed, 2),'quality':data['quality_check']})
        wer = sum(s['edits'] for s in samples) / max(1, sum(s['words'] for s in samples))
        report[voice][label] = {'wer':wer,'samples':samples}
        print(voice, label, 'WER', round(100*wer,2), '%', flush=True)
(OUT / 'pronunciation-comparison.json').write_text(json.dumps(report,ensure_ascii=False,indent=2),encoding='utf-8')
