"""Audio-driven actor worker. Run only on an approved, preinstalled GPU runtime.
No customer-supplied paths, URLs, graph, model, arguments, or code.
"""
import base64
import io
import json
import math
import os
import re
import subprocess
import sys
import tempfile
from pathlib import Path

REVISIONS = {"echo": "7e89489ca51c0d008fc1963ec6c03fc5bd0b9397", "wan": "1ea34ff48f87168174e12956e200b1d908b1c5ff"}
MAX_AUDIO = 4 * 1024 * 1024
MAX_IMAGE = 12 * 1024 * 1024
MAX_OUTPUT = 7 * 1024 * 1024
MAX_SECONDS = {"echo": 8, "wan": 12}


def decode(value, maximum):
    if not isinstance(value, str) or len(value) > 4 * ((maximum + 2) // 3):
        raise ValueError("invalid input size")
    raw = base64.b64decode(value, validate=True)
    if not raw or len(raw) > maximum:
        raise ValueError("invalid input size")
    return raw


def validate(data, engine):
    if not isinstance(data, dict) or set(data) != {"engine", "prompt", "seed", "image", "audio"} or engine not in REVISIONS or data["engine"] != engine:
        raise ValueError("invalid engine or input")
    prompt, seed = data["prompt"], data["seed"]
    if not isinstance(prompt, str) or not 3 <= len(prompt.strip()) <= 2000 or "\x00" in prompt or type(seed) is not int or not 1 <= seed < 2147483647:
        raise ValueError("invalid prompt or seed")
    return prompt.strip(), seed, decode(data["image"], MAX_IMAGE), decode(data["audio"], MAX_AUDIO)


def command(engine, python, root, weights, prompt, seed, ref, audio, output, duration):
    if engine == "echo":
        # Upstream caps frames to actual speech length and rounds to 4n+1.
        # Do not silently use the default 81-frame (3.24 s) limit.
        frames = 4 * math.ceil(duration * 25 / 4) + 1
        return [str(python), str(root / "infer_flash.py"), "--image_path", str(ref), "--audio_path", str(audio),
                "--prompt=" + prompt, "--num_inference_steps", "8", "--config_path", str(root / "config/config.yaml"),
                "--model_name", str(weights / "Wan2.1-Fun-V1.1-1.3B-InP"), "--ckpt_idx", "50000",
                "--transformer_path", str(weights / "transformer/diffusion_pytorch_model.safetensors"),
                "--save_path", str(output.parent), "--wav2vec_model_dir", str(weights / "chinese-wav2vec2-base"),
                "--sampler_name", "Flow_Unipc", "--video_length", str(frames), "--guidance_scale", "6.0",
                "--audio_guidance_scale", "3.0", "--audio_scale", "1.0", "--neg_scale", "1.0", "--neg_steps", "0",
                "--seed", str(seed), "--enable_teacache", "--teacache_threshold", "0.1",
                "--num_skip_start_steps", "5", "--riflex_k", "6", "--ulysses_degree", "1", "--ring_degree", "1",
                "--weight_dtype", "bfloat16", "--sample_size", "768", "768", "--fps", "25", "--add_prompt", "",
                "--negative_prompt", "", "--shift", "5.0"]
    if engine == "wan":
        return [str(python), str(root / "generate.py"), "--task", "s2v-14B", "--size", "1024*704",
                "--ckpt_dir", str(weights), "--offload_model", "True", "--convert_model_dtype",
                "--prompt=" + prompt, "--image", str(ref), "--audio", str(audio), "--base_seed", str(seed),
                "--save_file", str(output)]
    raise ValueError("invalid engine")


def run_command(args, timeout, cwd=None, env=None):
    subprocess.run(args, check=True, timeout=timeout, cwd=cwd, env=env, stdin=subprocess.DEVNULL,
                   stdout=subprocess.DEVNULL, stderr=subprocess.DEVNULL)


def probe(path):
    result = subprocess.check_output(["ffprobe", "-v", "error", "-protocol_whitelist", "file,pipe",
                                      "-show_streams", "-show_format", "-of", "json", str(path)], timeout=15)
    doc = json.loads(result)
    streams = doc.get("streams", [])
    v = next((s for s in streams if s.get("codec_type") == "video"), None)
    a = next((s for s in streams if s.get("codec_type") == "audio"), None)
    d = float(doc["format"]["duration"])
    if not math.isfinite(d) or d <= 0:
        raise ValueError("invalid duration")
    return d, v, a


def portrait_filter(reference_size, generated_size):
    """For near-9:16 references, reject aspect drift instead of silently letterboxing.
    Slight model rounding is safely removed by a centered crop.
    Other source shapes deliberately retain the entire composition.
    """
    rw, rh = reference_size
    gw, gh = generated_size
    target = 720 / 1280
    if abs((rw / rh) / target - 1) <= .04:
        if abs((gw / gh) / target - 1) > .06:
            raise RuntimeError("generated performance lost vertical framing")
        return "scale=720:1280:force_original_aspect_ratio=increase:force_divisible_by=2,crop=720:1280,setsar=1"
    return "scale=720:1280:force_original_aspect_ratio=decrease:force_divisible_by=2,pad=720:1280:(ow-iw)/2:(oh-ih)/2,setsar=1"


def run(data):
    engine = os.environ.get("STUDIO_AVATAR_ENGINE", "")
    prompt, seed, image, audio = validate(data, engine)
    root = Path(os.environ.get("STUDIO_AVATAR_REPO", "/opt/avatar-model")).resolve()
    weights = Path(os.environ.get("STUDIO_AVATAR_WEIGHTS", "/models/avatar")).resolve()
    python = root / ".venv/bin/python"
    actual = subprocess.check_output(["git", "-C", str(root), "rev-parse", "HEAD"], timeout=10, text=True).strip()
    if actual != REVISIONS[engine] or not python.is_file() or not weights.is_dir():
        raise RuntimeError("runtime not pinned or not installed")
    # All weights must already be installed and reviewed; never fetch them per request.
    env = dict(os.environ, HF_HUB_OFFLINE="1", TRANSFORMERS_OFFLINE="1", HF_DATASETS_OFFLINE="1")
    import torch
    if not torch.cuda.is_available():
        raise RuntimeError('GPU unavailable')
    minimum = 75 if engine == 'wan' else 11
    if torch.cuda.get_device_properties(0).total_memory < minimum * 1024**3:
        raise RuntimeError('GPU memory below approved engine class')
    from PIL import Image
    with tempfile.TemporaryDirectory(prefix="studio-actor-") as tmp:
        tmp = Path(tmp)
        with Image.open(io.BytesIO(image)) as im:
            if im.format not in ("JPEG", "PNG") or min(im.size) < 256 or im.width * im.height > 16_000_000:
                raise ValueError("invalid portrait")
            portrait = im.convert("RGB")
            portrait.thumbnail((1600, 1600))
            reference_size = portrait.size
            portrait.save(tmp / "reference.jpg", quality=95)
        src = tmp / "source-audio"
        src.write_bytes(audio)
        d, v, a = probe(src)
        if v or not a or not 1.5 <= d <= MAX_SECONDS[engine]:
            raise ValueError("invalid speech duration")
        wav = tmp / "speech.wav"
        run_command(["ffmpeg", "-nostdin", "-v", "error", "-y", "-protocol_whitelist", "file,pipe",
                     "-i", str(src), "-map", "0:a:0", "-ac", "1", "-ar", "16000", "-c:a", "pcm_s16le", str(wav)], 30)
        duration, _, _ = probe(wav)
        raw = tmp / "reference_output.mp4" if engine == "echo" else tmp / "generated.mp4"
        run_command(command(engine, python, root, weights, prompt, seed, tmp / "reference.jpg", wav, raw, duration),
                    780, cwd=root, env=env)
        vd, v, _ = probe(raw)
        if not v or min(int(v["width"]), int(v["height"])) < 256 or vd + 0.20 < duration:
            raise RuntimeError("generated performance too short")
        # Reuse the original voice, not another TTS. No loop, reverse, speed change or freeze-frame.
        # A few model frame-boundary milliseconds may be shorter than the audio; admission checks it.
        final = tmp / "result.mp4"
        run_command(["ffmpeg", "-nostdin", "-v", "error", "-y", "-protocol_whitelist", "file,pipe",
                     "-i", str(raw), "-i", str(src), "-map", "0:v:0", "-map", "1:a:0", "-t", f"{d:.6f}",
                     "-vf", portrait_filter(reference_size, (int(v["width"]), int(v["height"]))),
                     "-c:v", "libx264", "-pix_fmt", "yuv420p", "-preset", "fast", "-crf", "20",
                     "-c:a", "aac", "-b:a", "160k", "-movflags", "+faststart", str(final)], 60)
        fd, fv, fa = probe(final)
        if not fv or not fa or fa["codec_name"] != "aac" or abs(fd-d) > .25 or not 1000 <= final.stat().st_size <= MAX_OUTPUT:
            raise RuntimeError("invalid result")
        return {"engine": engine, "files": [{"filename": "performance.mp4", "mime": "video/mp4",
                    "bytes": final.stat().st_size, "b64": base64.b64encode(final.read_bytes()).decode()}]}


def handler(job):
    try:
        return run(job.get("input") or {})
    except (ValueError, TypeError):
        return {"error": "Invalid authorized avatar request"}
    except Exception:
        return {"error": "Avatar generation failed; check pinned runtime, model files and GPU capacity"}


if __name__ == "__main__":
    import runpod
    runpod.serverless.start({"handler": handler})
