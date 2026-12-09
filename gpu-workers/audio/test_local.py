"""Contract test without a GPU: validation and output encoding only (no model is loaded)."""
import os, subprocess, sys, tempfile, types
sys.modules.setdefault("runpod", types.SimpleNamespace(serverless=types.SimpleNamespace(start=lambda *_: None)))
os.environ["AUDIO_ENGINE"] = "sfx"
import handler

assert handler.handler({"input": {"engine": "music", "prompt": "lofi"}})["error"] == "engine not available on this worker"
assert handler.handler({"input": {"engine": "sfx", "prompt": "a"}})["error"] == "prompt length out of range"
assert handler.handler({"input": {"engine": "sfx", "prompt": "rain on a window", "seconds": 31}})["error"] == "duration out of range"
assert handler.handler({"input": {"engine": "sfx", "prompt": "rain on a window", "seconds": "x"}})["error"] == "invalid duration"
assert handler.handler({"input": {"engine": "sfx", "prompt": "rain", "lyrics": "la la"}})["error"] == "lyrics only apply to music"
assert handler.handler({"input": {"engine": "sfx", "prompt": "rain\x00", "seconds": 5}})["error"] == "prompt length out of range"
assert handler.validate({"engine": "sfx", "prompt": "busy Japanese restaurant ambience", "seconds": 10, "seed": 7})[3] == 7
with tempfile.TemporaryDirectory() as tmp:
    raw = os.path.join(tmp, "raw.wav")
    subprocess.run(["ffmpeg", "-nostdin", "-loglevel", "error", "-f", "lavfi", "-i", "anoisesrc=d=12:c=pink:a=0.2", raw], check=True)
    data, duration = handler.encode(raw, 10.0, "mp3", tmp)
    assert data[:3] == b"ID3" or data[0] == 0xFF, "mp3 expected"
    assert abs(duration - 10.0) < 0.15, duration
print("audio worker contract OK")
