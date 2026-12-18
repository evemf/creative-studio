# Creative Studio neural video/image worker: pinned ComfyUI (native nodes only) for RunPod Serverless.
# Build without weights (network volume) or with them baked in:
#   docker build -f gpu-workers/comfyui/Dockerfile -t <registry>/studio-comfyui:1 .
#   docker build -f gpu-workers/comfyui/Dockerfile --build-arg BAKE_MODELS=1 -t <registry>/studio-comfyui:1-wan22 .
FROM nvidia/cuda:12.8.1-cudnn-runtime-ubuntu24.04
ENV DEBIAN_FRONTEND=noninteractive PYTHONUNBUFFERED=1 COMFY_DIR=/comfyui
RUN apt-get update && apt-get install -y --no-install-recommends python3 python3-venv python3-dev git ffmpeg curl ca-certificates build-essential \
    && rm -rf /var/lib/apt/lists/*
RUN python3 -m venv /opt/comfy
ENV PATH=/opt/comfy/bin:$PATH
# ComfyUI GPL-3.0, pinned commit verified 2026-12-10 (contains Wan22ImageToVideoLatent, CreateVideo, SaveVideo).
ARG COMFY_COMMIT=9d1abc0aca81b7fc0fe8a7e8817560910e83ffac
RUN git clone https://github.com/comfyanonymous/ComfyUI.git /comfyui && git -C /comfyui checkout $COMFY_COMMIT \
    && pip install --no-cache-dir torch==2.8.0 torchvision==0.23.0 torchaudio==2.8.0 --index-url https://download.pytorch.org/whl/cu128 \
    && pip install --no-cache-dir -r /comfyui/requirements.txt && pip install --no-cache-dir runpod==1.7.13
WORKDIR /app
COPY gpu-workers/comfyui/handler.py gpu-workers/comfyui/extra_model_paths.yaml gpu-workers/comfyui/models.txt gpu-workers/comfyui/models-a14b.txt gpu-workers/comfyui/fetch_models.sh ./
ARG BAKE_MODELS=1
RUN if [ "$BAKE_MODELS" = "1" ]; then bash fetch_models.sh /comfyui/models; fi
RUN groupadd -g 10001 studio && useradd -u 10001 -g studio -m studio \
    && mkdir -p /comfyui/input /comfyui/output /comfyui/temp /comfyui/user /comfyui/models \
    && chown -R studio:studio /comfyui/input /comfyui/output /comfyui/temp /comfyui/user /app \
    && find /comfyui/models -type d -exec chown studio:studio {} +
# Same image outside RunPod: python -u /opt/eveliax/gateway.py (see gpu-workers/gateway/README.md)
COPY gpu-workers/gateway/gateway.py /opt/eveliax/gateway.py
USER 10001:10001
CMD ["python", "-u", "handler.py"]
