# Creative Studio voice worker for RunPod Serverless (GPU, CUDA 12).
FROM nvidia/cuda:12.4.1-cudnn-runtime-ubuntu22.04
ENV DEBIAN_FRONTEND=noninteractive PYTHONUNBUFFERED=1 HF_HOME=/models
RUN apt-get update && apt-get install -y --no-install-recommends python3 python3-venv python3-dev build-essential pkg-config libsndfile1 ffmpeg espeak-ng git ca-certificates \
    && rm -rf /var/lib/apt/lists/*
RUN python3 -m venv /opt/voice
ENV PATH=/opt/voice/bin:$PATH
WORKDIR /app
COPY gpu-workers/voice/requirements.txt .
# Match Chatterbox's PyTorch ABI and the CUDA 12.4 base explicitly.
# Keep pkg_resources for Perth 1.0.x, and show separate build phases in logs.
RUN python -m pip install --no-cache-dir --upgrade "pip==25.3" "setuptools==80.9.0" wheel
RUN python -m pip install --no-cache-dir --progress-bar off --index-url https://download.pytorch.org/whl/cu124 torch==2.6.0 torchaudio==2.6.0
RUN python -m pip install --no-cache-dir --progress-bar off -r requirements.txt && python -m pip check
RUN python -c "from kokoro import KPipeline; from chatterbox.mtl_tts import ChatterboxMultilingualTTS; import perth; assert callable(perth.PerthImplicitWatermarker), 'Perth watermark unavailable'"
COPY gpu-workers/voice/handler.py gpu-workers/voice/warmup.py ./
# Bake weights into the image to cut cold starts (no download on first request).
RUN groupadd -g 10001 studio && useradd -u 10001 -g studio -m studio \
    && mkdir -p /models && chown -R studio:studio /models /app
# Same image outside RunPod: python -u /opt/eveliax/gateway.py (see gpu-workers/gateway/README.md)
COPY gpu-workers/gateway/gateway.py /opt/eveliax/gateway.py
USER 10001:10001
RUN python warmup.py
CMD ["python", "-u", "handler.py"]
