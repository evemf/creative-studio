"""CPU stand-in for an audio worker, used only to test the gateway transport end to end.
It synthesises a plain sine tone (no model, no neural inference) of the requested length."""
import base64, io, math, struct, wave


def handler(job):
    inp = job["input"]
    seconds = float(inp.get("seconds", 1))
    rate = 22050
    buf = io.BytesIO()
    with wave.open(buf, "wb") as w:
        w.setnchannels(1)
        w.setsampwidth(2)
        w.setframerate(rate)
        w.writeframes(b"".join(struct.pack("<h", int(8000 * math.sin(2 * math.pi * 440 * i / rate))) for i in range(int(rate * seconds))))
    return {"audio_b64": base64.b64encode(buf.getvalue()).decode(), "engine": inp.get("engine")}
