# Build with an independently reviewed, checksum-verified weights directory:
# docker buildx build --build-context musetalk_weights=/absolute/path/to/approved-models \
#   -f gpu-workers/musetalk/Dockerfile -t studio-musetalk:1.5 .
# No weights are fetched at runtime; no commercial approval is implied by building.
FROM nvidia/cuda:11.8.0-cudnn8-devel-ubuntu22.04
ENV DEBIAN_FRONTEND=noninteractive PYTHONUNBUFFERED=1 HF_HUB_OFFLINE=1 TRANSFORMERS_OFFLINE=1 MUSETALK_ROOT=/opt/MuseTalk
RUN apt-get update && apt-get install -y --no-install-recommends python3 python3-venv python3-dev git ffmpeg ca-certificates build-essential libgl1 libglib2.0-0 libsndfile1 && rm -rf /var/lib/apt/lists/*
RUN git clone https://github.com/TMElyralab/MuseTalk.git /opt/MuseTalk && git -C /opt/MuseTalk checkout c7513c27150a86d8c11222a5058940269fd06196
WORKDIR /opt/MuseTalk
RUN python3 -m venv .venv
ENV PATH=/opt/MuseTalk/.venv/bin:$PATH
RUN pip install --no-cache-dir "pip==24.0" "setuptools==69.5.1" wheel && pip install --no-cache-dir torch==2.0.1 torchvision==0.15.2 torchaudio==2.0.2 --index-url https://download.pytorch.org/whl/cu118
RUN pip install --no-cache-dir -r requirements.txt && pip install --no-cache-dir mmengine==0.10.7 mmcv==2.0.1 -f https://download.openmmlab.com/mmcv/dist/cu118/torch2.0/index.html && pip install --no-cache-dir mmdet==3.1.0 mmpose==1.1.0 runpod==1.7.13 && pip check
COPY --from=musetalk_weights . /opt/MuseTalk/models/
# The external manifest must cover every required weight and config; fail if it does not.
RUN cd models && sha256sum --strict -c SHA256SUMS && for f in musetalkV15/musetalk.json musetalkV15/unet.pth sd-vae/config.json sd-vae/diffusion_pytorch_model.bin whisper/config.json whisper/pytorch_model.bin whisper/preprocessor_config.json dwpose/dw-ll_ucoco_384.pth face-parse-bisent/79999_iter.pth face-parse-bisent/resnet18-5c106cde.pth; do test -s "$f" && grep -F "  $f" SHA256SUMS >/dev/null || exit 1; done
COPY gpu-workers/musetalk/handler.py /app/handler.py
COPY gpu-workers/gateway/gateway.py /opt/eveliax/gateway.py
RUN groupadd -g 10001 studio && useradd -u 10001 -g studio -m studio && git config --system --add safe.directory /opt/MuseTalk
WORKDIR /app
USER 10001:10001
CMD ["python","-u","/app/handler.py"]
