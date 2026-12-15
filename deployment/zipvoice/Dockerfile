FROM python:3.11-slim
ENV PYTHONDONTWRITEBYTECODE=1 PYTHONUNBUFFERED=1 CUDA_VISIBLE_DEVICES="" OMP_NUM_THREADS=2 MKL_NUM_THREADS=2 HF_HUB_OFFLINE=1
RUN apt-get update && apt-get install -y --no-install-recommends git ffmpeg espeak-ng libsndfile1 libgomp1 && rm -rf /var/lib/apt/lists/*
RUN git clone https://github.com/ErikUPV/ZipVoice-CA.git /opt/zipvoice && git -C /opt/zipvoice checkout 5ba80c78b0c854497fec14a316b03746355e754f
RUN pip install --no-cache-dir --index-url https://download.pytorch.org/whl/cpu torch==2.6.0 torchaudio==2.6.0
RUN pip install --no-cache-dir -r /opt/zipvoice/requirements_zipvoice.txt 'fastapi==0.115.12' 'uvicorn==0.34.2' 'python-multipart==0.0.20'
# Official CPU wheel matching the existing torch ABI; never upgrade torch or install CUDA.
RUN pip install --no-cache-dir --find-links https://k2-fsa.github.io/k2/cpu.html 'k2==1.24.4.dev20261124+cpu.torch2.6.0' 'torch==2.6.0+cpu' 'torchaudio==2.6.0+cpu' \
 && python -c "import torch, torchaudio, k2; assert torch.__version__ == '2.6.0+cpu' and torchaudio.__version__ == '2.6.0+cpu'; x=torch.tensor([-2.,0.,2.]); assert all(torch.isfinite(fn(x)).all().item() for fn in (k2.swoosh_l_forward,k2.swoosh_r_forward)); print('k2 CPU activation check passed')" \
 && pip check
RUN useradd -u 10011 -m studio && mkdir /models /app && chown studio:studio /models /app
COPY server.py runtime_limits.py fetch_models.py acceptance.py /app/
USER studio
WORKDIR /app
CMD ["uvicorn","server:app","--host","0.0.0.0","--port","8000","--workers","1"]
