FROM python:3.11-slim
ENV PYTHONDONTWRITEBYTECODE=1 PYTHONUNBUFFERED=1 CUDA_VISIBLE_DEVICES="" OMP_NUM_THREADS=2 MKL_NUM_THREADS=2 HF_HUB_OFFLINE=1 PIP_NO_CACHE_DIR=1
RUN apt-get update && apt-get install -y --no-install-recommends git ffmpeg espeak-ng libsndfile1 libgomp1 && rm -rf /var/lib/apt/lists/*
RUN git clone https://github.com/ErikUPV/ZipVoice-CA.git /opt/zipvoice && git -C /opt/zipvoice checkout 5ba80c78b0c854497fec14a316b03746355e754f
# CPU-only torch first, then an exact lock with torch held by a constraint. The upstream
# requirements leave torch unpinned and add evaluation-only packages (pyannote.audio, funasr,
# s3prl, transformers: +2 GB) whose resolution drifts between builds and can upgrade torch past
# the k2 wheel ABI. Inference needs none of them.
RUN pip install --index-url https://download.pytorch.org/whl/cpu torch==2.6.0 torchaudio==2.6.0 \
 && printf 'torch==2.6.0+cpu\ntorchaudio==2.6.0+cpu\n' > /etc/pip-torch.txt
COPY requirements.lock /tmp/requirements.lock
RUN pip install -c /etc/pip-torch.txt --find-links https://k2-fsa.github.io/icefall/piper_phonemize.html -r /tmp/requirements.lock \
 && pip install -c /etc/pip-torch.txt --find-links https://k2-fsa.github.io/k2/cpu.html 'k2==1.24.4.dev20261124+cpu.torch2.6.0' \
 && pip check \
 && python -c "import torch, torchaudio, k2; assert torch.__version__ == '2.6.0+cpu' and torchaudio.__version__ == '2.6.0+cpu'; x=torch.tensor([-2.,0.,2.]); assert all(torch.isfinite(fn(x)).all().item() for fn in (k2.swoosh_l_forward,k2.swoosh_r_forward)); print('k2 CPU activation check passed')" \
 && cd /opt/zipvoice && python -m zipvoice.bin.infer_zipvoice --help >/dev/null \
 && python -c "from piper_phonemize import phonemize_espeak; assert phonemize_espeak('Bon dia a tothom', 'ca')[0]; print('Catalan espeak tokenizer ready')"
RUN useradd -u 10011 -m studio && mkdir /models /app && chown studio:studio /models /app
COPY server.py runtime_limits.py audio_io.py test_audio_io.py test_clone_contract.py test_runtime_limits.py fetch_models.py acceptance.py /app/
USER studio
WORKDIR /app
CMD ["uvicorn","server:app","--host","0.0.0.0","--port","8000","--workers","1"]
