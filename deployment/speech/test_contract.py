"""Real-engine contract test, run inside the container after the models are fetched:
   docker compose run --rm speech python test_contract.py
Synthesises one sentence per language with Piper and transcribes the Spanish one with Whisper."""
import base64, io, os, wave
os.environ.setdefault("SPEECH_TOKEN", "t" * 40)
from fastapi.testclient import TestClient
import server
server.TOKEN = os.environ["SPEECH_TOKEN"]
# Deterministic segmentation regressions, before any model inference.
for text in ("a" * 1000, "Hola. " + "paraula " * 100, "   "):
    parts = server.sentences(text)
    assert all(0 < len(part) <= 220 for part in parts), parts
    assert "".join("".join(parts).split()) == "".join(text.split())
c = TestClient(server.app)
H = {"Authorization": "Bearer " + server.TOKEN}
assert c.post("/tts", json={"text": "hola", "language": "es"}).status_code == 401
assert c.post("/tts", json={"text": "hola", "language": "fr"}, headers=H).status_code == 422
assert c.post("/tts", json={"text": "hola", "language": "es", "voice": "en-joe"}, headers=H).status_code == 422
samples = {"ca": "Bon dia. Avui aprendrem a fer un bon pa amb massa mare.", "es": "Buenos días. Hoy vamos a aprender a hacer pan con masa madre.", "en": "Good morning. Today we will learn to bake sourdough bread."}
for lang, text in samples.items():
    r = c.post("/tts", json={"text": text, "language": lang}, headers=H)
    assert r.status_code == 200, r.text
    d = r.json()
    assert d["audio_protocol"] == "piper-pcm-v2"
    assert d["synthesis_profile"] == server.profile_name(d["voice"])
    assert " ".join(segment["text"] for segment in d["segments"]) == text
    if lang == "ca":
        assert d["quality_check"]["checked_segments"] >= 1, d["quality_check"]
        print("Ona local pronunciation repair:", d["quality_check"])
    w = wave.open(io.BytesIO(base64.b64decode(d["audio_b64"])))
    assert w.getnframes() / w.getframerate() > 1.5 and len(d["segments"]) == 2 and d["segments"][1]["start"] > d["segments"][0]["end"]
    print(lang, "tts", round(d["duration"], 2), "s", d["voice"])
    alt = [k for k, v in server.models.VOICES.items() if v[0] == lang and k != d["voice"]][0]
    r2 = c.post("/tts", json={"text": text, "language": lang, "voice": alt}, headers=H)
    assert r2.status_code == 200 and r2.json()["voice"] == alt, r2.text
    print(lang, "second voice", alt, round(r2.json()["duration"], 2), "s")
    if lang == "ca":
        assert r2.json()["quality_check"]["checked_segments"] >= 1, r2.json()["quality_check"]
        print("Pau local pronunciation repair:", r2.json()["quality_check"])
    if d["voice"] in server.voice_profiles.ADAPTIVE_VOICES:
        assert d["quality_check"]["checked_segments"] >= 1, d["quality_check"]
        print(d["voice"], "adaptive repair:", d["quality_check"])
    if alt in server.voice_profiles.ADAPTIVE_VOICES:
        assert r2.json()["synthesis_profile"] == server.profile_name(alt)
        assert r2.json()["quality_check"]["checked_segments"] >= 1, r2.json()["quality_check"]
        print(alt, "adaptive repair:", r2.json()["quality_check"])
    if lang == "es":
        wav = base64.b64decode(d["audio_b64"])
r = c.post("/transcribe", files={"file": ("a.wav", wav, "audio/wav")}, data={"language": "es"}, headers=H)
assert r.status_code == 200, r.text
text = " ".join(s["text"] for s in r.json()["segments"]).lower()
assert "masa madre" in text or "pan" in text, text
print("whisper:", text)
print("speech contract OK")
