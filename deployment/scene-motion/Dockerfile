FROM python:3.11-slim-bookworm
RUN apt-get update && apt-get install -y --no-install-recommends git curl ca-certificates ffmpeg && rm -rf /var/lib/apt/lists/*
RUN pip install --no-cache-dir torch==2.5.1 torchvision==0.20.1 --index-url https://download.pytorch.org/whl/cpu
RUN pip install --no-cache-dir setuptools==75.8.2 wheel==0.45.1
RUN SAM2_BUILD_CUDA=0 pip install --no-cache-dir --no-build-isolation 'git+https://github.com/facebookresearch/sam2.git@2b90b9f5ceec907a1c18123530e92e794ad901a4' && pip install --no-cache-dir opencv-python-headless==4.10.0.84 numpy==1.26.4
RUN mkdir -p /models && curl --fail --retry 3 -L https://dl.fbaipublicfiles.com/segment_anything_2/092824/sam2.1_hiera_tiny.pt -o /models/sam2.1_hiera_tiny.pt
WORKDIR /app
COPY segment.py render.py server.py test_scene.py /app/
ENV OMP_NUM_THREADS=4 MKL_NUM_THREADS=4
RUN useradd -m studio
USER studio
ENTRYPOINT ["python"]
CMD ["/app/server.py"]
