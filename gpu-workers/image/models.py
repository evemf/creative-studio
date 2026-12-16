"""Model download, integrity check and torch-free conversion for the image worker.

IS-Net (background removal) is published as ONNX by the rembg project.
Real-ESRGAN realesr-general-x4v3 (SRVGGNetCompact) is published as a PyTorch
checkpoint; it is converted here to ONNX without installing torch: the zip
checkpoint is unpickled with a restricted loader and the 32-block network is
rebuilt with onnx.helper. Every download is verified against a pinned SHA-256.
"""
import hashlib
import io
import os
import pickle
import urllib.request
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
    if not url.startswith("https://"):
        raise RuntimeError(f"Model URL must be HTTPS: {name}")
    # nosemgrep: python.lang.security.audit.dynamic-urllib-use-detected.dynamic-urllib-use-detected -- URL comes from the pinned MODELS table (not job input), HTTPS only, and the file is rejected unless its SHA-256 matches.
    urllib.request.urlretrieve(url, tmp)
    got = sha256(tmp)
    if got != digest:
        tmp.unlink(missing_ok=True)
        raise RuntimeError(f"SHA-256 mismatch for {name}: {got}")
    tmp.replace(path)
    return path


class _Storage:
    def __init__(self, key, dtype):
        self.key, self.dtype = key, dtype


def _rebuild_tensor(storage, offset, size, stride, *_):
    return ("tensor", storage, offset, tuple(size), tuple(stride))


class _Unpickler(pickle.Unpickler):
    """Only what a plain state_dict needs; any other global is refused."""
    DTYPES = {"FloatStorage": np.float32, "HalfStorage": np.float16}

    def find_class(self, module, name):
        if module == "torch._utils" and name == "_rebuild_tensor_v2":
            return _rebuild_tensor
        if module == "collections" and name == "OrderedDict":
            import collections
            return collections.OrderedDict
        if module == "torch" and name in self.DTYPES:
            return name
        # nosemgrep: python.lang.security.deserialization.pickle.avoid-pickle -- this IS the mitigation: a restricted Unpickler that only allows the tensor-rebuild globals of a plain state_dict.
        raise pickle.UnpicklingError(f"Global no permitido: {module}.{name}")

    def persistent_load(self, pid):
        _, storage_type, key, _location, _numel = pid
        return _Storage(key, self.DTYPES[storage_type])


def load_state_dict(path: Path) -> dict:
    with zipfile.ZipFile(path) as z:
        root = z.namelist()[0].split("/")[0]
        obj = _Unpickler(io.BytesIO(z.read(f"{root}/data.pkl"))).load()
        if isinstance(obj, dict) and ("params" in obj or "params_ema" in obj):
            obj = obj.get("params_ema", obj.get("params"))
        out = {}
        for k, (_, st, offset, size, stride) in obj.items():
            raw = np.frombuffer(z.read(f"{root}/data/{st.key}"), dtype=st.dtype)
            arr = np.lib.stride_tricks.as_strided(raw[offset:], shape=size, strides=[s * raw.itemsize for s in stride])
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
