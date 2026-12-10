# Creative Studio voice worker for RunPod Serverless (GPU, CUDA 12).
FROM nvidia/cuda:12.4.1-cudnn-runtime-ubuntu22.04
ENV DEBIAN_FRONTEND=noninteractive PYTHONUNBUFFERED=1 HF_HOME=/models
RUN apt-get update && apt-get install -y --no-install-recommends python3 python3-venv ffmpeg espeak-ng git \
    && rm -rf /var/lib/apt/lists/*
RUN python3 -m venv /opt/voice
ENV PATH=/opt/voice/bin:$PATH
WORKDIR /app
COPY gpu-workers/voice/requirements.txt .
RUN python -m pip install --no-cache-dir -r requirements.txt
COPY gpu-workers/voice/handler.py gpu-workers/voice/warmup.py ./
# Bake weights into the image to cut cold starts (no download on first request).
RUN python warmup.py
CMD ["python", "-u", "handler.py"]
