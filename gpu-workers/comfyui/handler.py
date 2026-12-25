"""RunPod Serverless worker running a pinned ComfyUI with native nodes only (no custom nodes).

Input  {"workflow": {API graph}, "images": [{"name": "studio-<32 hex>.png", "b64": "..."}]?}
Output {"files": [{"filename", "mime", "b64", "bytes"}], "prompt_id", "seconds"}
Models are read from the network volume (/runpod-volume/models) when present, otherwise from the image.
Every node class must be in ALLOWED_NODES; uploaded image names are fixed-format; outputs are size-capped.
"""
import base64
import copy
import pathlib
import shutil
import threading
import json
import os
import re
import subprocess
import sys
import time
import urllib.error
import urllib.parse
from http.client import HTTPConnection
import uuid

COMFY = "http://127.0.0.1:8188"
COMFY_DIR = "/comfyui"
MAX_NODES = 60
MAX_IMAGE_BYTES = 12 * 1024 * 1024
MAX_OUTPUT_BYTES = int(os.environ.get("MAX_OUTPUT_BYTES", str(18 * 1024 * 1024)))
# A 1080×1920 result may be read from local ComfyUI up to this size, then re-encoded below MAX_OUTPUT_BYTES.
LOCAL_FILE_LIMIT = int(os.environ.get("LOCAL_FILE_LIMIT", str(160 * 1024 * 1024)))
JOB_TIMEOUT = int(os.environ.get("JOB_TIMEOUT", "900"))
# A job may ask for more time (10 s shots, 50 steps, A14B) up to this ceiling; RunPod's executionTimeout
# for the request is set by the platform from the same authorized value.
MAX_JOB_TIMEOUT = int(os.environ.get("MAX_JOB_TIMEOUT", "5400"))
IMAGE_NAME = re.compile(r"^studio-[a-f0-9]{32}\.(png|jpg|jpeg|webp)$")
MODEL_NAME = re.compile(r"^[A-Za-z0-9_.-]+\.safetensors$")
UPSCALE_NAME = re.compile(r"^[A-Za-z0-9_.-]+\.(pth|safetensors)$")
ALLOWED_NODES = {
    "UNETLoader", "CLIPLoader", "DualCLIPLoader", "VAELoader", "CLIPVisionLoader", "CLIPVisionEncode", "CLIPTextEncode", "ModelSamplingSD3", "ModelSamplingAuraFlow",
    "KSampler", "KSamplerAdvanced", "VAEDecode", "VAEEncode", "EmptyHunyuanLatentVideo", "EmptySD3LatentImage", "EmptyLatentImage",
    "FluxKontextImageScale", "TextEncodeQwenImageEditPlus", "CFGNorm", "Wan22ImageToVideoLatent", "WanImageToVideo", "LoadImage", "ImageScale", "CreateVideo", "SaveVideo", "SaveImage", "ConditioningZeroOut",
    # Directed shots: camera trajectory (Wan 2.2 Fun Camera), 10 s continuation, neural upscaling. All native ComfyUI.
    "WanCameraEmbedding", "WanCameraImageToVideo", "ImageFromBatch", "ImageBatch", "UpscaleModelLoader", "ImageUpscaleWithModel",
    "WanVaceToVideo", "TrimVideoLatent", "RepeatImageBatch", "MaskToImage", "ImageToMask", "ImageCompositeMasked",
}
MIME = {".mp4": "video/mp4", ".webm": "video/webm", ".png": "image/png", ".jpg": "image/jpeg", ".jpeg": "image/jpeg", ".webp": "image/webp"}
_server = None
_job_lock = threading.Lock()


def local_request(method, path, data=None, headers=None, timeout=30, limit=4 * 1024 * 1024):
    # The worker may talk only to its own loopback ComfyUI. No proxies or redirects.
    origin = urllib.parse.urlsplit(COMFY)
    if origin.scheme != "http" or origin.hostname != "127.0.0.1" or origin.username or origin.password or origin.path or origin.query or origin.fragment:
        raise ValueError("invalid local service")
    target = urllib.parse.urlsplit(path)
    if method not in ("GET", "POST") or target.scheme or target.netloc or target.fragment or not path.startswith("/") or path.startswith("//") or any(ord(c)<32 for c in path):
        raise ValueError("invalid local request")
    conn = HTTPConnection("127.0.0.1", origin.port or 8188, timeout=timeout)
    try:
        conn.request(method, path, body=data, headers=headers or {})
        response = conn.getresponse()
        if response.status != 200:
            raise urllib.error.HTTPError("http://127.0.0.1",response.status,"local service request failed",None,None)
        payload = response.read(limit + 1)
        if len(payload) > limit:
            raise RuntimeError("local response exceeds limit")
        return payload
    finally:
        conn.close()

def http(method, path, body=None, timeout=30, raw=False):
    data = None if body is None else (body if isinstance(body, bytes) else json.dumps(body).encode())
    headers = {"Content-Type": "application/json"} if body is not None and not isinstance(body, bytes) else {}
    try:
        payload = local_request(method,path,data,headers,timeout,LOCAL_FILE_LIMIT if raw else 4*1024*1024)
    except RuntimeError as e:
        # A single oversized output file is reported like an oversized job, so callers see one clear cause.
        if raw and str(e) == "local response exceeds limit":
            raise RuntimeError("output too large") from e
        raise
    return payload if raw else json.loads(payload or b"{}")


def start_comfy():
    """Launch ComfyUI once per worker; model paths prefer the network volume."""
    global _server
    if _server is not None and _server.poll() is None:
        return
    args = ["/opt/comfy/bin/python", "/comfyui/main.py", "--listen", "127.0.0.1", "--port", "8188", "--disable-auto-launch", "--disable-metadata"]
    if os.path.isdir("/runpod-volume/models"):
        args += ["--extra-model-paths-config", os.path.join(os.path.dirname(__file__), "extra_model_paths.yaml")]
    _server = subprocess.Popen(args, stdout=sys.stdout, stderr=sys.stderr, shell=False, cwd="/comfyui")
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
        if node["class_type"] == "RepeatImageBatch":
            amount = node["inputs"].get("amount")
            if type(amount) is not int or not 1 <= amount <= 121:
                raise ValueError("invalid repeat count")
        for key, value in node["inputs"].items():
            if key in ("unet_name", "clip_name", "clip_name1", "clip_name2", "vae_name", "clip_vision_name", "ckpt_name") and (not isinstance(value, str) or not MODEL_NAME.fullmatch(value)):
                raise ValueError("invalid model name")
            if node["class_type"] == "UpscaleModelLoader" and key == "model_name" and (not isinstance(value, str) or not UPSCALE_NAME.fullmatch(value)):
                raise ValueError("invalid model name")
            if node["class_type"] == "LoadImage" and key == "image" and (not isinstance(value, str) or not IMAGE_NAME.fullmatch(value)):
                raise ValueError("invalid input image name")
            if key == "filename_prefix" and (not isinstance(value, str) or not re.fullmatch(r"[a-z0-9_/-]{1,40}", value) or value.startswith("/") or ".." in value):
                raise ValueError("invalid output prefix")
    timeout = data.get("timeout", JOB_TIMEOUT)
    if isinstance(timeout, bool) or not isinstance(timeout, int) or not 60 <= timeout <= MAX_JOB_TIMEOUT:
        raise ValueError("invalid timeout")
    images = data.get("images") or []
    if not isinstance(images, list) or len(images) > 2:
        raise ValueError("invalid images")
    decoded = []
    for im in images:
        name = im.get("name") if isinstance(im, dict) else None
        if not isinstance(name, str) or not IMAGE_NAME.fullmatch(name):
            raise ValueError("invalid image name")
        raw = base64.b64decode(im.get("b64") or "", validate=True)
        if not raw or len(raw) > MAX_IMAGE_BYTES:
            raise ValueError("invalid image size")
        decoded.append((name, raw))
    return wf, decoded, timeout


MODEL_INPUTS = {"UNETLoader": ("unet_name",), "CLIPLoader": ("clip_name",),
                "DualCLIPLoader": ("clip_name1", "clip_name2"),
                "VAELoader": ("vae_name",), "CLIPVisionLoader": ("clip_name",),
                "UpscaleModelLoader": ("model_name",)}


def combo_choices(spec):
    """Loader choices in either object_info format: [[names...], {...}] or ["COMBO", {"options": [...]}]."""
    if isinstance(spec, (list, tuple)) and spec:
        if isinstance(spec[0], list):
            return spec[0]
        if spec[0] == "COMBO" and len(spec) > 1 and isinstance(spec[1], dict) and isinstance(spec[1].get("options"), list):
            return spec[1]["options"]
    return None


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
        inputs = catalog[cls].get("input", {})
        for field in MODEL_INPUTS.get(cls, ()):
            spec = inputs.get("required", {}).get(field, inputs.get("optional", {}).get(field))
            value = node["inputs"].get(field)
            choices = combo_choices(spec)
            if choices is None:
                raise RuntimeError("comfyui cannot verify loader: " + cls + "/" + field)
            if not isinstance(value, str) or value not in choices:
                raise RuntimeError("comfyui missing model: " + cls + "/" + str(value)[:100])


def upload(name, raw):
    boundary = uuid.uuid4().hex
    body = (f"--{boundary}\r\nContent-Disposition: form-data; name=\"image\"; filename=\"{name}\"\r\nContent-Type: application/octet-stream\r\n\r\n").encode() + raw \
        + f"\r\n--{boundary}\r\nContent-Disposition: form-data; name=\"overwrite\"\r\n\r\ntrue\r\n--{boundary}--\r\n".encode()
    local_request("POST","/upload/image",body,{"Content-Type":"multipart/form-data; boundary="+boundary},60)


def collect(history, token):
    files, total = [], 0
    for out in (history.get("outputs") or {}).values():
        for key in ("videos", "images", "gifs"):
            for f in out.get(key) or []:
                if f.get("type") != "output":
                    continue
                name, sub = f.get("filename", ""), f.get("subfolder", "")
                ext = os.path.splitext(name)[1].lower()
                if ext not in MIME or "/" in name or "\\" in name or sub != "studio-jobs/" + token:
                    continue
                q = urllib.parse.urlencode({"filename": name, "subfolder": sub, "type": "output"})
                raw = http("GET", "/view?" + q, timeout=120, raw=True)
                if ext == ".mp4" and len(raw) > MAX_OUTPUT_BYTES:
                    raw = fit_mp4(raw, MAX_OUTPUT_BYTES)
                total += len(raw)
                if total > MAX_OUTPUT_BYTES:
                    raise RuntimeError("output too large")
                files.append({"filename": name, "mime": MIME[ext], "b64": base64.b64encode(raw).decode(), "bytes": len(raw)})
    return files


def fit_mp4(raw, limit):
    """Same frames and frame rate, H.264 at the lowest CRF that fits the response limit (never resized)."""
    tmp = pathlib.Path("/tmp") / ("studio-fit-" + uuid.uuid4().hex)
    tmp.mkdir(mode=0o700)
    try:
        src = tmp / "in.mp4"
        src.write_bytes(raw)
        for crf in ("19", "22", "25"):
            out = tmp / ("out-" + crf + ".mp4")
            subprocess.run(["ffmpeg", "-nostdin", "-v", "error", "-y", "-i", str(src), "-map", "0:v:0", "-c:v", "libx264", "-preset", "medium",
                            "-crf", crf, "-pix_fmt", "yuv420p", "-movflags", "+faststart", "-an", str(out)], check=True, timeout=600,
                           stdout=subprocess.DEVNULL, stderr=subprocess.DEVNULL)
            if out.stat().st_size <= limit:
                return out.read_bytes()
        raise RuntimeError("output too large")
    except (subprocess.CalledProcessError, subprocess.TimeoutExpired, OSError) as e:
        raise RuntimeError("output too large") from e
    finally:
        shutil.rmtree(tmp, ignore_errors=True)


def isolate_workflow(wf, images, token):
    """No LoadImage may access an earlier job's file, even if its name is known."""
    wf = copy.deepcopy(wf)
    names = {}
    isolated = []
    for name, raw in images:
        if name in names:
            raise ValueError("duplicate input image")
        new = "studio-" + uuid.uuid4().hex + pathlib.Path(name).suffix
        names[name] = new
        isolated.append((new, raw))
    for node in wf.values():
        inputs = node["inputs"]
        if node["class_type"] == "LoadImage":
            name = inputs.get("image")
            if not isinstance(name, str) or name not in names:
                raise ValueError("input image not supplied by this job")
            inputs["image"] = names[name]
        if node["class_type"] in ("SaveImage", "SaveVideo"):
            inputs["filename_prefix"] = "studio-jobs/" + token + "/render"
    return wf, isolated


def stop_comfy():
    global _server
    if _server is None:
        return
    if _server.poll() is None:
        _server.terminate()
        try:
            _server.wait(timeout=15)
        except subprocess.TimeoutExpired:
            _server.kill()
            _server.wait(timeout=15)
    _server = None


def cleanup_job(token, images):
    root = pathlib.Path(COMFY_DIR).resolve()
    for name, _ in images:
        if IMAGE_NAME.fullmatch(name):
            (root / "input" / name).unlink(missing_ok=True)
    output = root / "output" / "studio-jobs" / token
    if output.is_symlink():
        output.unlink()
    elif output.is_dir():
        shutil.rmtree(output)


def handler(job):
    # A worker's ComfyUI server is shared across warm jobs, not across simultaneous requests.
    with _job_lock:
        return run_job(job)


def run_job(job):
    started = time.monotonic()
    token = uuid.uuid4().hex
    try:
        wf, images, timeout = validate(job.get("input") or {})
        wf, images = isolate_workflow(wf, images, token)
    except (ValueError, TypeError, base64.binascii.Error) as e:
        return {"error": str(e)[:200]}
    prompt_id = None
    dispatched = False
    terminal = False
    try:
        start_comfy()
        preflight_workflow(wf)
        for name, raw in images:
            upload(name, raw)
        dispatched = True
        prompt_id = http("POST", "/prompt", {"prompt": wf, "client_id": "studio"})["prompt_id"]
        if not isinstance(prompt_id, str) or not re.fullmatch(r"[A-Za-z0-9_-]{1,120}", prompt_id):
            raise RuntimeError("invalid prompt id")
        while time.monotonic() - started < timeout:
            hist = http("GET", "/history/" + prompt_id)
            entry = hist.get(prompt_id)
            if entry:
                status = entry.get("status") or {}
                if status.get("status_str") == "error":
                    terminal = True
                    return {"error": "comfyui execution error"}
                if status.get("completed"):
                    terminal = True
                    files = collect(entry, token)
                    if not files:
                        return {"error": "no output files"}
                    return {"files": files, "prompt_id": prompt_id, "seconds": round(time.monotonic() - started, 1)}
            time.sleep(2)
        return {"error": "timeout"}
    except urllib.error.HTTPError as e:
        return {"error": f"comfyui http {e.code}"}
    except (RuntimeError, urllib.error.URLError, OSError, KeyError, ValueError) as e:
        return {"error": str(e)[:200]}
    finally:
        # Never leave an unknown running prompt on a warm worker. Stop before deleting inputs.
        try:
            if not terminal:
                if dispatched:
                    stop_comfy()
            elif prompt_id is not None:
                try:
                    http("POST", "/history", {"delete": [prompt_id]}, timeout=10)
                except Exception:
                    stop_comfy()
            cleanup_job(token, images)
        except Exception:
            stop_comfy()
            raise RuntimeError("private job cleanup failed")


if __name__ == "__main__":
    import runpod
    runpod.serverless.start({"handler": handler})
