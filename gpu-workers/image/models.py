"""Model download, integrity check and torch-free conversion for the image worker.

IS-Net (background removal) is published as ONNX by the rembg project.
Real-ESRGAN realesr-general-x4v3 (SRVGGNetCompact) is published as a PyTorch
checkpoint; it is converted here to ONNX without installing torch: the zip
checkpoint metadata is parsed as data without executing pickle reducers and the 32-block network is
rebuilt with onnx.helper. Every download is verified against a pinned SHA-256.
"""
import hashlib
import os
import pickletools
import http.client
import urllib.parse
import zipfile
from pathlib import Path

import numpy as np
import onnx
from onnx import TensorProto, helper, numpy_helper

MODEL_DIR = Path(os.environ.get("MODEL_DIR", "/models"))
MODELS = {
    "isnet-general-use.onnx": (
        "https://github.com/danielgatis/rembg/releases/download/v0.0.0/isnet-general-use.onnx",
        "60920e99c45464f2ba57bee2ad08c919a52bbf852739e96947fbb4358c0d964a"),
    "realesr-general-x4v3.pth": (
        "https://github.com/xinntao/Real-ESRGAN/releases/download/v0.2.5.0/realesr-general-x4v3.pth",
        "8dc7edb9ac80ccdc30c3a5dca6616509367f05fbc184ad95b731f05bece96292"),
    # Identity consistency: YuNet face detector (MIT) and SFace recognizer (Apache-2.0), OpenCV Zoo.
    "face_detection_yunet_2023mar.onnx": (
        "https://huggingface.co/opencv/face_detection_yunet/resolve/main/face_detection_yunet_2023mar.onnx",
        "8f2383e4dd3cfbb4553ea8718107fc0423210dc964f9f4280604804ed2552fa4"),
    "face_recognition_sface_2021dec.onnx": (
        "https://huggingface.co/opencv/face_recognition_sface/resolve/main/face_recognition_sface_2021dec.onnx",
        "0ba9fbfa01b5270c96627c4ef784da859931e02f04419c829e83484087c34e79"),
}


def sha256(path: Path) -> str:
    h = hashlib.sha256()
    with open(path, "rb") as f:
        for chunk in iter(lambda: f.read(1 << 20), b""):
            h.update(chunk)
    return h.hexdigest()


def fetch(name: str) -> Path:
    url, digest = MODELS[name]
    MODEL_DIR.mkdir(parents=True, exist_ok=True)
    path = MODEL_DIR / name
    if path.exists() and sha256(path) == digest:
        return path
    tmp = path.with_suffix(".part")
    # All origins and redirects must be HTTPS and explicitly permitted.
    # A model is committed only after its pinned SHA-256 matches.
    allowed={"github.com","release-assets.githubusercontent.com","objects.githubusercontent.com","huggingface.co","cdn-lfs.huggingface.co","cdn-lfs-us-1.huggingface.co","cdn-lfs.hf.co","cdn-lfs-us-1.hf.co","cas-bridge.xethub.hf.co"}
    if tmp.is_symlink():raise RuntimeError("unsafe model temporary path")
    try:
        for _ in range(6):
            p=urllib.parse.urlsplit(url)
            if p.scheme!="https" or p.hostname not in allowed or p.username or p.password or p.port not in (None,443) or p.fragment:
                raise RuntimeError("unapproved model source")
            conn=http.client.HTTPSConnection(p.hostname,timeout=120)
            try:
                conn.request("GET",urllib.parse.urlunsplit(("", "",p.path or "/",p.query,"")))
                response=conn.getresponse()
                if response.status in (301,302,303,307,308):
                    location=response.getheader("Location")
                    if not location:raise RuntimeError("invalid model redirect")
                    url=urllib.parse.urljoin(url,location)
                    continue
                if response.status!=200:raise RuntimeError("model download failed")
                count=0
                with tmp.open("xb") as out:
                    while True:
                        chunk=response.read(1024*1024)
                        if not chunk:break
                        count+=len(chunk)
                        if count>512*1024*1024:raise RuntimeError("model exceeds limit")
                        out.write(chunk)
                break
            finally:conn.close()
        else:raise RuntimeError("too many model redirects")
    except Exception:
        tmp.unlink(missing_ok=True)
        raise
    got = sha256(tmp)
    if got != digest:
        tmp.unlink(missing_ok=True)
        raise RuntimeError(f"SHA-256 mismatch for {name}: {got}")
    tmp.replace(path)
    return path


# Decode the tiny protocol-2 data language used by the pinned PyTorch checkpoint.
# No pickle.load/Unpickler, dynamic imports, constructors or arbitrary reducers.
def checkpoint_metadata(data: bytes):
    if len(data) > 2 * 1024 * 1024:
        raise ValueError("metadata too large")
    stack, memo, mark = [], {}, object()
    globals_allowed = {"collections OrderedDict", "torch._utils _rebuild_tensor_v2",
                       "torch FloatStorage", "torch HalfStorage"}
    def group():
        pos = len(stack) - 1
        while pos >= 0 and stack[pos] is not mark:
            pos -= 1
        if pos < 0:
            raise ValueError("missing mark")
        items = stack[pos + 1:]
        del stack[pos:]
        return items
    def pairs(target, items):
        if not isinstance(target, dict) or len(items) % 2:
            raise ValueError("invalid mapping")
        for i in range(0, len(items), 2):
            key = items[i]
            if not isinstance(key, str):
                raise ValueError("invalid mapping key")
            target[key] = items[i + 1]
    for i, (op, arg, pos) in enumerate(pickletools.genops(data)):
        if i > 100000 or len(stack) > 10000 or len(memo) > 10000:
            raise ValueError("metadata complexity")
        name = op.name
        if name == "PROTO":
            if arg != 2:
                raise ValueError("unsupported checkpoint protocol")
        elif name == "MARK":
            stack.append(mark)
        elif name == "EMPTY_DICT":
            stack.append({})
        elif name == "EMPTY_TUPLE":
            stack.append(())
        elif name in ("BINUNICODE", "SHORT_BINSTRING", "BINSTRING"):
            if not isinstance(arg, str) or len(arg) > 1000:
                raise ValueError("invalid text")
            stack.append(arg)
        elif name in ("BININT", "BININT1", "BININT2", "LONG1", "LONG4"):
            if abs(arg) > 100000000:
                raise ValueError("integer too large")
            stack.append(arg)
        elif name in ("NEWTRUE", "NEWFALSE", "NONE"):
            stack.append({"NEWTRUE": True, "NEWFALSE": False, "NONE": None}[name])
        elif name == "GLOBAL":
            if arg not in globals_allowed:
                raise ValueError("unexpected checkpoint global")
            stack.append(("global", arg))
        elif name in ("BINPUT", "LONG_BINPUT"):
            if not 0 <= arg < 10000:
                raise ValueError("memo index")
            memo[arg] = stack[-1]
        elif name in ("BINGET", "LONG_BINGET"):
            stack.append(memo[arg])
        elif name == "TUPLE":
            stack.append(tuple(group()))
        elif name in ("TUPLE1", "TUPLE2", "TUPLE3"):
            n = int(name[-1])
            values = tuple(stack[-n:])
            del stack[-n:]
            stack.append(values)
        elif name == "BINPERSID":
            value = stack.pop()
            if not isinstance(value, tuple) or len(value) != 5:
                raise ValueError("storage tuple")
            tag, dtype, key, location, count = value
            if tag != "storage" or dtype not in (("global", "torch FloatStorage"), ("global", "torch HalfStorage")) or not isinstance(key, str) or not key.isascii() or not key.isdigit() or not isinstance(count, int) or not 1 <= count <= 20000000:
                raise ValueError("invalid storage descriptor")
            stack.append(("storage", key, dtype[1], count))
        elif name == "REDUCE":
            args, symbol = stack.pop(), stack.pop()
            if symbol == ("global", "collections OrderedDict") and args == ():
                stack.append({})
            elif symbol == ("global", "torch._utils _rebuild_tensor_v2") and isinstance(args, tuple) and len(args) == 6:
                storage, offset, size, stride, grad, hooks = args
                if not isinstance(storage, tuple) or len(storage) != 4 or storage[0] != "storage":
                    raise ValueError("invalid tensor storage")
                stack.append(("tensor", storage, offset, size, stride))
            else:
                raise ValueError("unexpected metadata reducer")
        elif name == "SETITEM":
            val, key = stack.pop(), stack.pop()
            pairs(stack[-1], [key, val])
        elif name == "SETITEMS":
            items = group()
            pairs(stack[-1], items)
        elif name == "BUILD":
            # PyTorch state_dict OrderedDict may carry only _metadata.
            state = stack.pop()
            if not isinstance(stack[-1], dict) or not isinstance(state, dict) or set(state) - {"_metadata"}:
                raise ValueError("unsupported metadata state")
        elif name == "STOP":
            if len(stack) != 1 or pos != len(data) - 1 or not isinstance(stack[0], dict):
                raise ValueError("invalid checkpoint end")
            return stack[0]
        else:
            raise ValueError("unsupported checkpoint opcode: " + name)
    raise ValueError("incomplete checkpoint")


def load_state_dict(path: Path) -> dict:
    # Validate the actual file again at the trust boundary, even for direct callers.
    if path.stat().st_size > 64 * 1024 * 1024 or sha256(path) != MODELS["realesr-general-x4v3.pth"][1]:
        raise ValueError("unapproved checkpoint")
    with zipfile.ZipFile(path) as z:
        names = z.namelist()
        if not names or len(names) != len(set(names)) or len(names) > 512 or sum(i.file_size for i in z.infolist()) > 64 * 1024 * 1024:
            raise ValueError("invalid checkpoint archive")
        root = names[0].split("/")[0]
        metadata = z.getinfo(f"{root}/data.pkl")
        if metadata.file_size > 2 * 1024 * 1024:
            raise ValueError("metadata too large")
        obj = checkpoint_metadata(z.read(metadata))
        if "params" in obj or "params_ema" in obj:
            obj = obj.get("params_ema", obj.get("params"))
        if not isinstance(obj, dict) or not 1 <= len(obj) <= 256:
            raise ValueError("invalid state dict")
        out = {}
        for k, tensor in obj.items():
            if not isinstance(tensor, tuple) or len(tensor) != 5 or tensor[0] != "tensor":
                raise ValueError("invalid tensor")
            _, (_, key, dtype_name, count), offset, size, stride = tensor
            if not isinstance(offset, int) or offset < 0 or not isinstance(size, tuple) or not isinstance(stride, tuple) or not 1 <= len(size) <= 4 or len(size) != len(stride):
                raise ValueError("invalid tensor geometry")
            if any(type(n) is not int or not 1 <= n <= 8192 for n in size) or any(type(n) is not int or n < 0 for n in stride):
                raise ValueError("invalid tensor dimension")
            if offset + sum((n - 1) * st for n, st in zip(size, stride)) >= count:
                raise ValueError("tensor exceeds storage")
            dtype = np.dtype(np.float32 if dtype_name == "torch FloatStorage" else np.float16)
            info = z.getinfo(f"{root}/data/{key}")
            if info.file_size != count * dtype.itemsize:
                raise ValueError("invalid storage size")
            raw = z.read(info)
            # ndarray checks the supplied buffer; unlike as_strided it cannot read beyond it.
            arr = np.ndarray(size, dtype=dtype, buffer=raw, offset=offset * dtype.itemsize, strides=tuple(st * dtype.itemsize for st in stride))
            out[k] = np.ascontiguousarray(arr).astype(np.float32)
        return out


def build_srvgg_onnx(sd: dict, scale: int = 4) -> onnx.ModelProto:
    convs = sorted({int(k.split(".")[1]) for k in sd if k.endswith(".weight") and sd[k].ndim == 4})
    nodes, inits = [], []
    x = "input"
    for i, idx in enumerate(convs):
        w, b = f"w{idx}", f"b{idx}"
        inits += [numpy_helper.from_array(sd[f"body.{idx}.weight"], w), numpy_helper.from_array(sd[f"body.{idx}.bias"], b)]
        nodes.append(helper.make_node("Conv", [x, w, b], [f"c{idx}"], pads=[1, 1, 1, 1]))
        x = f"c{idx}"
        if i < len(convs) - 1:
            slope = sd[f"body.{idx + 1}.weight"].reshape(-1, 1, 1)
            inits.append(numpy_helper.from_array(slope.astype(np.float32), f"s{idx}"))
            nodes.append(helper.make_node("PRelu", [x, f"s{idx}"], [f"a{idx}"]))
            x = f"a{idx}"
    nodes.append(helper.make_node("DepthToSpace", [x], ["shuffled"], blocksize=scale, mode="CRD"))
    inits.append(numpy_helper.from_array(np.array([1, 1, scale, scale], dtype=np.float32), "scales"))
    nodes.append(helper.make_node("Resize", ["input", "", "scales"], ["base"], mode="nearest"))
    nodes.append(helper.make_node("Add", ["shuffled", "base"], ["output"]))
    graph = helper.make_graph(nodes, "srvgg", [helper.make_tensor_value_info("input", TensorProto.FLOAT, [1, 3, None, None])],
                              [helper.make_tensor_value_info("output", TensorProto.FLOAT, [1, 3, None, None])], inits)
    model = helper.make_model(graph, opset_imports=[helper.make_opsetid("", 17)], ir_version=8)  # readable by any onnxruntime >= 1.10
    onnx.checker.check_model(model)
    return model


def realesrgan_onnx() -> Path:
    out = MODEL_DIR / "realesr-general-x4v3.onnx"
    if out.exists():
        return out
    model = build_srvgg_onnx(load_state_dict(fetch("realesr-general-x4v3.pth")))
    tmp = out.with_suffix(".onnx.part")
    onnx.save(model, tmp)
    tmp.replace(out)
    return out


if __name__ == "__main__":
    print(fetch("isnet-general-use.onnx"))
    print(fetch("face_detection_yunet_2023mar.onnx"))
    print(fetch("face_recognition_sface_2021dec.onnx"))
    print(realesrgan_onnx())
