"""RunPod Serverless worker for Creative Studio sound design.

One handler, two images (their Python dependencies are incompatible):
  sfx    MOSS-SoundEffect v2.0 (OpenMOSS, Apache-2.0 code and weights): sound effects
         and ambiences from text, 48 kHz, up to 30 s per generation.
  music  ACE-Step v1 3.5B (ACE Studio / StepFun, Apache-2.0 code and weights):
         instrumental or sung music from tags and optional lyrics, up to 240 s.
AUDIO_ENGINE selects the engine baked into the image; any other request is refused.

Input  {"engine", "prompt", "seconds", "seed"?, "lyrics"? (music), "format": "mp3"|"wav"}
Output {"audio_b64", "format", "duration_s", "sample_rate", "engine", "model", "license", "seed"}
Nothing is persisted on the worker; every job uses its own temp dir.
"""
import base64
import glob
import os
import random
import re
import subprocess
import tempfile

import runpod

ENGINE = os.environ.get("AUDIO_ENGINE", "")
MODELS = {
    "sfx": ("OpenMOSS-Team/MOSS-SoundEffect-v2.0", "Apache-2.0"),
    "music": ("ACE-Step/ACE-Step-v1-3.5B", "Apache-2.0"),
}
LIMITS = {"sfx": (1.0, 30.0), "music": (5.0, 240.0)}
MAX_PROMPT = 600
MAX_LYRICS = 4000
CONTROL = re.compile(r"[\x00-\x08\x0b-\x1f\x7f]")

_pipe = None


def pipeline():
    global _pipe
    if _pipe is not None:
        return _pipe
    if ENGINE == "sfx":
        import torch
        from moss_soundeffect_v2 import MossSoundEffectPipeline
        _pipe = MossSoundEffectPipeline.from_pretrained(os.environ.get("MODEL_DIR", MODELS["sfx"][0]), torch_dtype=torch.bfloat16, device="cuda")
    elif ENGINE == "music":
        from acestep.pipeline_ace_step import ACEStepPipeline
        _pipe = ACEStepPipeline(checkpoint_dir=os.environ.get("MODEL_DIR", "/models/ace-step"), dtype="bfloat16", torch_compile=False)
    else:
        raise RuntimeError("AUDIO_ENGINE not configured")
    return _pipe


def validate(data):
    engine = data.get("engine")
    if engine not in MODELS or engine != ENGINE:
        raise ValueError("engine not available on this worker")
    prompt = str(data.get("prompt", "")).strip()
    if not 3 <= len(prompt) <= MAX_PROMPT or CONTROL.search(prompt):
        raise ValueError("prompt length out of range")
    try:
        seconds = float(data.get("seconds", 10))
    except (TypeError, ValueError, OverflowError):
        raise ValueError("invalid duration")
    lo, hi = LIMITS[engine]
    if not lo <= seconds <= hi:
        raise ValueError("duration out of range")
    seed = data.get("seed")
    if seed is None:
        seed = random.randint(0, 2**31 - 1)
    if not isinstance(seed, int) or not 0 <= seed < 2**31:
        raise ValueError("invalid seed")
    lyrics = str(data.get("lyrics") or "").strip()
    if engine == "sfx" and lyrics:
        raise ValueError("lyrics only apply to music")
    if len(lyrics) > MAX_LYRICS or CONTROL.sub("", lyrics.replace("\n", " ")) != lyrics.replace("\n", " "):
        raise ValueError("invalid lyrics")
    fmt = "wav" if data.get("format") == "wav" else "mp3"
    return engine, prompt, seconds, seed, lyrics, fmt


def generate(engine, prompt, seconds, seed, lyrics, tmp):
    pipe = pipeline()
    wav = os.path.join(tmp, "raw.wav")
    if engine == "sfx":
        import torchaudio
        audio = pipe(prompt=prompt, seconds=seconds, num_inference_steps=int(os.environ.get("SFX_STEPS", "100")), cfg_scale=4.0, sigma_shift=5.0, seed=seed)
        torchaudio.save(wav, audio[0].detach().float().cpu(), pipe.sample_rate)
        return wav
    out_dir = os.path.join(tmp, "music")
    os.makedirs(out_dir)
    pipe(format="wav", audio_duration=seconds, prompt=prompt, lyrics=lyrics or "[instrumental]", infer_step=int(os.environ.get("MUSIC_STEPS", "60")),
         guidance_scale=15.0, scheduler_type="euler", cfg_type="apg", omega_scale=10.0, manual_seeds=[seed], guidance_interval=0.5,
         guidance_interval_decay=0.0, min_guidance_scale=3.0, use_erg_tag=True, use_erg_lyric=True, use_erg_diffusion=True,
         oss_steps=None, guidance_scale_text=0.0, guidance_scale_lyric=0.0, save_path=os.path.join(out_dir, "out.wav"))
    found = sorted(glob.glob(os.path.join(out_dir, "*.wav")))
    if not found:
        raise RuntimeError("no audio produced")
    return found[0]


def encode(wav, seconds, fmt, tmp):
    """Trim to the requested length, loudness-normalise and encode."""
    target = os.path.join(tmp, "out." + fmt)
    codec = ["-codec:a", "libmp3lame", "-q:a", "2"] if fmt == "mp3" else ["-codec:a", "pcm_s16le"]
    subprocess.run(["ffmpeg", "-nostdin", "-loglevel", "error", "-y", "-i", wav, "-t", f"{seconds:.3f}", "-af", "loudnorm=I=-16:TP=-1.5:LRA=11", "-ar", "48000", *codec, target], check=True, timeout=300)
    probe = subprocess.run(["ffprobe", "-v", "error", "-show_entries", "format=duration", "-of", "default=nw=1:nk=1", target], check=True, capture_output=True, text=True, timeout=60)
    with open(target, "rb") as f:
        return f.read(), float(probe.stdout.strip() or 0)


def handler(job):
    data = job.get("input") or {}
    try:
        engine, prompt, seconds, seed, lyrics, fmt = validate(data)
    except ValueError as e:
        return {"error": str(e)}
    with tempfile.TemporaryDirectory() as tmp:
        try:
            wav = generate(engine, prompt, seconds, seed, lyrics, tmp)
            payload, duration = encode(wav, seconds, fmt, tmp)
        except (ValueError, RuntimeError, subprocess.CalledProcessError) as e:
            return {"error": str(e)[:200]}
    if duration <= 0:
        return {"error": "empty audio"}
    model, license_id = MODELS[engine]
    return {"audio_b64": base64.b64encode(payload).decode(), "format": fmt, "duration_s": round(duration, 2), "sample_rate": 48000,
            "engine": engine, "model": model, "license": license_id, "seed": seed}


if __name__ == "__main__":
    runpod.serverless.start({"handler": handler})
