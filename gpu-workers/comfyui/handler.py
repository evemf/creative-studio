"""RunPod Serverless worker running a pinned ComfyUI with native nodes only (no custom nodes).

Input  {"workflow": {API graph}, "images": [{"name": "studio-<32 hex>.png", "b64": "..."}]?}
Output {"files": [{"filename", "mime", "b64", "bytes"}], "prompt_id", "seconds"}
Models are read from the network volume (/runpod-volume/models) when present, otherwise from the image.
Every node class must be in ALLOWED_NODES; uploaded image names are fixed-format; outputs are size-capped.
"""
import base64
import json
import os
import re
import subprocess
import sys
import time
import urllib.error
import urllib.parse
import urllib.request
import uuid

COMFY = os.environ.get("COMFY_URL", "http://127.0.0.1:8188")
COMFY_DIR = os.environ.get("COMFY_DIR", "/comfyui")
MAX_NODES = 60
MAX_IMAGE_BYTES = 12 * 1024 * 1024
MAX_OUTPUT_BYTES = int(os.environ.get("MAX_OUTPUT_BYTES", str(18 * 1024 * 1024)))
JOB_TIMEOUT = int(os.environ.get("JOB_TIMEOUT", "900"))
IMAGE_NAME = re.compile(r"^studio-[a-f0-9]{32}\.(png|jpg|jpeg|webp)$")
MODEL_NAME = re.compile(r"^[A-Za-z0-9_.-]+\.safetensors$")
ALLOWED_NODES = {
    "UNETLoader", "CLIPLoader", "VAELoader", "CLIPVisionLoader", "CLIPVisionEncode", "CLIPTextEncode", "ModelSamplingSD3", "ModelSamplingAuraFlow",
    "KSampler", "KSamplerAdvanced", "VAEDecode", "VAEEncode", "EmptyHunyuanLatentVideo", "EmptySD3LatentImage", "EmptyLatentImage",
    "FluxKontextImageScale", "TextEncodeQwenImageEditPlus", "CFGNorm", "Wan22ImageToVideoLatent", "WanImageToVideo", "LoadImage", "ImageScale", "CreateVideo", "SaveVideo", "SaveImage", "ConditioningZeroOut",
}
MIME = {".mp4": "video/mp4", ".webm": "video/webm", ".png": "image/png", ".jpg": "image/jpeg", ".jpeg": "image/jpeg", ".webp": "image/webp"}
_server = None


def http(method, path, body=None, timeout=30, raw=False):
    data = None if body is None else (body if isinstance(body, bytes) else json.dumps(body).encode())
    req = urllib.request.Request(COMFY + path, data=data, method=method)
    if body is not None and not isinstance(body, bytes):
        req.add_header("Content-Type", "application/json")
    with urllib.request.urlopen(req, timeout=timeout) as r:
        payload = r.read()
    return payload if raw else json.loads(payload or b"{}")


def start_comfy():
    """Launch ComfyUI once per worker; model paths prefer the network volume."""
    global _server
    if _server is not None and _server.poll() is None:
        return
    args = [sys.executable, os.path.join(COMFY_DIR, "main.py"), "--listen", "127.0.0.1", "--port", "8188", "--disable-auto-launch", "--disable-metadata"]
    if os.path.isdir("/runpod-volume/models"):
        args += ["--extra-model-paths-config", os.path.join(os.path.dirname(__file__), "extra_model_paths.yaml")]
    _server = subprocess.Popen(args, stdout=sys.stdout, stderr=sys.stderr)
    deadline = time.time() + 300
    while time.time() < deadline:
        try:
            http("GET", "/system_stats", timeout=5)
            return
        except (urllib.error.URLError, ConnectionError, OSError):
            if _server.poll() is not None:
                raise RuntimeError("ComfyUI exited during start")
            time.sleep(1)
    raise RuntimeError("ComfyUI did not start")


def validate(data):
    wf = data.get("workflow")
    if not isinstance(wf, dict) or not 1 <= len(wf) <= MAX_NODES:
        raise ValueError("invalid workflow")
    for nid, node in wf.items():
        if not isinstance(node, dict) or node.get("class_type") not in ALLOWED_NODES or not isinstance(node.get("inputs"), dict):
            raise ValueError("node not allowed: " + str(node.get("class_type") if isinstance(node, dict) else nid)[:60])
        for key, value in node["inputs"].items():
            if key in ("unet_name", "clip_name", "vae_name", "clip_vision_name", "ckpt_name") and (not isinstance(value, str) or not MODEL_NAME.match(value)):
                raise ValueError("invalid model name")
            if node["class_type"] == "LoadImage" and key == "image" and (not isinstance(value, str) or not IMAGE_NAME.match(value)):
                raise ValueError("invalid input image name")
            if key == "filename_prefix" and (not isinstance(value, str) or not re.match(r"^[a-z0-9_/-]{1,40}$", value) or ".." in value):
                raise ValueError("invalid output prefix")
    images = data.get("images") or []
    if not isinstance(images, list) or len(images) > 2:
        raise ValueError("invalid images")
    decoded = []
    for im in images:
        name = im.get("name") if isinstance(im, dict) else None
        if not isinstance(name, str) or not IMAGE_NAME.match(name):
            raise ValueError("invalid image name")
        raw = base64.b64decode(im.get("b64") or "", validate=True)
        if not raw or len(raw) > MAX_IMAGE_BYTES:
            raise ValueError("invalid image size")
        decoded.append((name, raw))
    return wf, decoded


MODEL_INPUTS = {"UNETLoader": "unet_name", "CLIPLoader": "clip_name",
                "VAELoader": "vae_name", "CLIPVisionLoader": "clip_name"}


def preflight_workflow(wf):
    """Check actual native nodes and loader choices inside the already authorized
    worker. No new GPU job, weight download or customer input is sent."""
    catalog = {}
    for node in wf.values():
        cls = node["class_type"]
        if cls not in catalog:
            info = http("GET", "/object_info/" + cls, timeout=15)
            detail = info.get(cls) if isinstance(info, dict) else None
            if not isinstance(detail, dict):
                raise RuntimeError("comfyui missing native node: " + cls)
            catalog[cls] = detail
        field = MODEL_INPUTS.get(cls)
        if field is None:
            continue
        required = catalog[cls].get("input", {}).get("required", {})
        value = node["inputs"].get(field)
        choices = required.get(field)
        if not isinstance(choices, (list, tuple)) or not choices or not isinstance(choices[0], list):
            raise RuntimeError("comfyui cannot verify loader: " + cls)
        if not isinstance(value, str) or value not in choices[0]:
            raise RuntimeError("comfyui missing model: " + cls + "/" + str(value)[:100])


def upload(name, raw):
    boundary = uuid.uuid4().hex
    body = (f"--{boundary}\r\nContent-Disposition: form-data; name=\"image\"; filename=\"{name}\"\r\nContent-Type: application/octet-stream\r\n\r\n").encode() + raw \
        + f"\r\n--{boundary}\r\nContent-Disposition: form-data; name=\"overwrite\"\r\n\r\ntrue\r\n--{boundary}--\r\n".encode()
    req = urllib.request.Request(COMFY + "/upload/image", data=body, method="POST")
    req.add_header("Content-Type", "multipart/form-data; boundary=" + boundary)
    with urllib.request.urlopen(req, timeout=60) as r:
        if r.status != 200:
            raise RuntimeError("upload failed")


def collect(history):
    files, total = [], 0
    for out in (history.get("outputs") or {}).values():
        for key in ("videos", "images", "gifs"):
            for f in out.get(key) or []:
                if f.get("type") != "output":
                    continue
                name, sub = f.get("filename", ""), f.get("subfolder", "")
                ext = os.path.splitext(name)[1].lower()
                if ext not in MIME or "/" in name or ".." in sub:
                    continue
                q = urllib.parse.urlencode({"filename": name, "subfolder": sub, "type": "output"})
                raw = http("GET", "/view?" + q, timeout=120, raw=True)
                total += len(raw)
                if total > MAX_OUTPUT_BYTES:
                    raise RuntimeError("output too large")
                files.append({"filename": name, "mime": MIME[ext], "b64": base64.b64encode(raw).decode(), "bytes": len(raw)})
    return files


def handler(job):
    started = time.time()
    try:
        wf, images = validate(job.get("input") or {})
    except (ValueError, TypeError, base64.binascii.Error) as e:
        return {"error": str(e)[:200]}
    try:
        start_comfy()
        preflight_workflow(wf)
        for name, raw in images:
            upload(name, raw)
        prompt_id = http("POST", "/prompt", {"prompt": wf, "client_id": "studio"})["prompt_id"]
        while time.time() - started < JOB_TIMEOUT:
            hist = http("GET", "/history/" + prompt_id)
            entry = hist.get(prompt_id)
            if entry:
                status = entry.get("status") or {}
                if status.get("status_str") == "error":
                    return {"error": "comfyui execution error"}
                if status.get("completed"):
                    files = collect(entry)
                    if not files:
                        return {"error": "no output files"}
                    return {"files": files, "prompt_id": prompt_id, "seconds": round(time.time() - started, 1)}
            time.sleep(2)
        return {"error": "timeout"}
    except urllib.error.HTTPError as e:
        return {"error": f"comfyui http {e.code}"}
    except (RuntimeError, urllib.error.URLError, OSError, KeyError) as e:
        return {"error": str(e)[:200]}


if __name__ == "__main__":
    import runpod
    runpod.serverless.start({"handler": handler})
