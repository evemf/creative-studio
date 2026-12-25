"""Contract test without GPU: validation, upload, polling and output collection against a fake ComfyUI."""
import base64, json, os, sys, threading, types
from http.server import BaseHTTPRequestHandler, HTTPServer
sys.modules.setdefault("runpod", types.SimpleNamespace(serverless=types.SimpleNamespace(start=lambda *_: None)))
import handler

state = {"uploads": [], "prompts": [], "deleted": []}
MP4 = b"\x00\x00\x00\x18ftypmp42" + b"\x00" * 100

class Fake(BaseHTTPRequestHandler):
    def log_message(self, *a): pass
    def reply(self, code, body, ctype="application/json"):
        self.send_response(code); self.send_header("Content-Type", ctype); self.end_headers(); self.wfile.write(body)
    def do_GET(self):
        if self.path == "/system_stats": return self.reply(200, b"{}")
        if self.path.startswith("/object_info/"):
            cls = self.path.rsplit("/", 1)[1]
            info = {"input": {"required": {}}}
            if cls == "UNETLoader": info["input"]["required"]["unet_name"] = [["wan2.2_ti2v_5B_fp16.safetensors"], {}]
            if cls == "ImageScale": return self.reply(200, b"{}")
            return self.reply(200, json.dumps({cls: info}).encode())
        if self.path.startswith("/history/"):
            pid = self.path.rsplit("/", 1)[1]
            sub = state["prompts"][-1]["prompt"]["3"]["inputs"]["filename_prefix"].rsplit("/", 1)[0]
            return self.reply(200, json.dumps({pid: {"status": {"completed": True, "status_str": "success"}, "outputs": {"11": {"videos": [{"filename": "wan_00001_.mp4", "subfolder": sub, "type": "output"}, {"filename": "../x.mp4", "subfolder": "", "type": "output"}]}}}}).encode())
        if self.path.startswith("/view?"): return self.reply(200, MP4, "video/mp4")
        self.reply(404, b"{}")
    def do_POST(self):
        n = int(self.headers.get("Content-Length", 0)); body = self.rfile.read(n)
        if self.path == "/upload/image": state["uploads"].append(len(body)); return self.reply(200, b"{}")
        if self.path == "/history": state["deleted"].append(json.loads(body)); return self.reply(200, b"{}")
        if self.path == "/prompt": state["prompts"].append(json.loads(body)); return self.reply(200, b'{"prompt_id":"abc123"}')
        self.reply(404, b"{}")

srv = HTTPServer(("127.0.0.1", 0), Fake); threading.Thread(target=srv.serve_forever, daemon=True).start()
handler.COMFY = f"http://127.0.0.1:{srv.server_port}"
handler._server = types.SimpleNamespace(poll=lambda: None)  # ComfyUI "already running"
wf = {"1": {"class_type": "UNETLoader", "inputs": {"unet_name": "wan2.2_ti2v_5B_fp16.safetensors", "weight_dtype": "default"}},
      "2": {"class_type": "LoadImage", "inputs": {"image": "studio-" + "a" * 32 + ".png"}},
      "3": {"class_type": "SaveVideo", "inputs": {"filename_prefix": "studio/wan", "format": "mp4", "codec": "h264"}}}
img = base64.b64encode(b"\x89PNG\r\n\x1a\n" + b"0" * 50).decode()
assert handler.handler({"input": {"workflow": {"1": {"class_type": "ShellExec", "inputs": {}}}}})["error"].startswith("node not allowed")
assert handler.handler({"input": {"workflow": {"1": {"class_type": "UNETLoader", "inputs": {"unet_name": "../../etc/passwd"}}}}})["error"] == "invalid model name"
assert handler.handler({"input": {"workflow": {"2": {"class_type": "LoadImage", "inputs": {"image": "../a.png"}}}}})["error"] == "invalid input image name"
assert handler.handler({"input": {"workflow": wf, "images": [{"name": "evil.png", "b64": img}]}})["error"] == "invalid image name"
r = handler.handler({"input": {"workflow": wf, "images": [{"name": "studio-" + "a" * 32 + ".png", "b64": img}]}})
assert "files" in r, r
assert len(r["files"]) == 1 and r["files"][0]["mime"] == "video/mp4" and base64.b64decode(r["files"][0]["b64"]) == MP4, r
assert state["uploads"] and state["prompts"][0]["prompt"]["1"]["class_type"] == "UNETLoader"
bad = {"1": {"class_type": "UNETLoader", "inputs": {"unet_name": "missing.safetensors"}}}
before = len(state["prompts"])
assert handler.handler({"input": {"workflow": bad}})["error"].startswith("comfyui missing model")
assert handler.handler({"input": {"workflow": {"1": {"class_type": "ImageScale", "inputs": {}}}}})["error"].startswith("comfyui missing native node")
assert len(state["prompts"]) == before
assert state["deleted"] == [{"delete": ["abc123"]}]
assert handler.handler({"input": {"workflow": wf}})["error"] == "input image not supplied by this job"
assert state["prompts"][0]["prompt"]["2"]["inputs"]["image"] != wf["2"]["inputs"]["image"]
handler.MAX_OUTPUT_BYTES = 10
assert handler.handler({"input": {"workflow": wf, "images": [{"name": "studio-" + "a" * 32 + ".png", "b64": img}]}})["error"] == "output too large"
# Directed-shot nodes are allowed; anything else still is not. Timeout is bounded.
directed = {"1": {"class_type": "UpscaleModelLoader", "inputs": {"model_name": "../evil.pth"}}}
assert handler.handler({"input": {"workflow": directed}})["error"] == "invalid model name"
for cls in ("WanCameraEmbedding", "WanCameraImageToVideo", "ImageFromBatch", "ImageBatch", "ImageUpscaleWithModel"):
    assert cls in handler.ALLOWED_NODES, cls
assert handler.handler({"input": {"workflow": wf, "timeout": 10}})["error"] == "invalid timeout"
assert handler.handler({"input": {"workflow": wf, "timeout": 99999}})["error"] == "invalid timeout"
assert handler.handler({"input": {"workflow": wf, "timeout": True}})["error"] == "invalid timeout"
# Loader choices in the newer COMBO format are understood.
assert handler.combo_choices(["COMBO", {"options": ["RealESRGAN_x2plus.pth"]}]) == ["RealESRGAN_x2plus.pth"]
assert handler.combo_choices([["a.safetensors"], {}]) == ["a.safetensors"]
assert handler.combo_choices("INT") is None
handler.MAX_OUTPUT_BYTES = 18 * 1024 * 1024
ok = handler.handler({"input": {"workflow": wf, "timeout": 1800, "images": [{"name": "studio-" + "a" * 32 + ".png", "b64": img}]}})
assert "files" in ok, ok
# Large results are re-encoded (same frames) to fit the response, never resized or silently dropped.
import subprocess as _sp, tempfile as _tf
with _tf.TemporaryDirectory() as d:
    src = os.path.join(d, "noise.mp4")
    _sp.run(["ffmpeg", "-v", "error", "-f", "lavfi", "-i", "nullsrc=s=320x568:r=24,geq=random(1)*255:128:128", "-frames:v", "48", "-c:v", "libx264", "-crf", "0", "-pix_fmt", "yuv420p", src], check=True)
    raw = open(src, "rb").read()
    small = handler.fit_mp4(raw, len(raw) // 2)
    assert len(small) <= len(raw) // 2 and small[4:8] == b"ftyp", len(small)
    probe = _sp.run(["ffprobe", "-v", "error", "-count_packets", "-select_streams", "v:0", "-show_entries", "stream=nb_read_packets,width", "-of", "csv=p=0", "-"], input=small, capture_output=True, check=True).stdout.decode().strip()
    assert probe == "320,48", probe
    try:
        handler.fit_mp4(raw, 1000)
        raise AssertionError("must refuse")
    except RuntimeError as e:
        assert str(e) == "output too large"
print("comfyui worker contract OK")

# Verify both independent FLUX encoders without starting GPU inference.
original_http = handler.http
try:
    handler.http = lambda method, path, **kw: {"DualCLIPLoader": {"input": {"required": {"clip_name1": [["clip_l.safetensors"], {}], "clip_name2": ["COMBO", {"options": ["t5xxl.safetensors"]}]}}}}
    dual = {"1": {"class_type": "DualCLIPLoader", "inputs": {"clip_name1": "clip_l.safetensors", "clip_name2": "t5xxl.safetensors", "type": "flux"}}}
    handler.validate({"workflow": dual})
    handler.preflight_workflow(dual)
    dual["1"]["inputs"]["clip_name2"] = "missing.safetensors"
    try:
        handler.preflight_workflow(dual)
        raise AssertionError("missing second encoder accepted")
    except RuntimeError as e:
        assert "missing model" in str(e)
    dual["1"]["inputs"]["clip_name2"] = "../unsafe.safetensors"
    try:
        handler.validate({"workflow": dual})
        raise AssertionError("unsafe encoder accepted")
    except ValueError as e:
        assert "invalid model name" in str(e)
finally:
    handler.http = original_http
