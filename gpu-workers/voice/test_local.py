"""Smoke test without a GPU: checks validation and text chunking only."""
import sys, types
sys.modules.setdefault("runpod", types.SimpleNamespace(serverless=types.SimpleNamespace(start=lambda *_: None)))
import handler

assert handler.handler({"input": {"engine": "kokoro", "text": ""}})["error"]
assert handler.handler({"input": {"engine": "kokoro", "text": "hola", "speed": 3}})["error"]
assert handler.handler({"input": {"engine": "x", "text": "hola"}})["error"] == "unknown engine"
long = "Frase de prueba número uno. " * 80
parts = handler.chunks(long)
assert all(len(p) <= 280 for p in parts) and "".join(parts).replace(" ", "") == long.replace(" ", "")
print("worker validation OK", len(parts), "chunks")

assert handler.handler({"input": {"text": "hola", "speed": "bad"}})["error"] == "invalid speed"
assert handler.handler({"input": {"text": "hola", "speed": None}})["error"] == "invalid speed"
