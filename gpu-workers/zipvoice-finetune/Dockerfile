# RunPod serverless worker: real fine-tuning of ZipVoice-CA on the owner's corpus.
# Pinned sources; the training module name is read from the pinned recipe at build time.
FROM pytorch/pytorch:2.5.1-cuda12.1-cudnn9-runtime
ENV PYTHONUNBUFFERED=1 HF_HUB_DISABLE_TELEMETRY=1
RUN apt-get update && apt-get install -y --no-install-recommends git ffmpeg espeak-ng libsndfile1 && rm -rf /var/lib/apt/lists/*
RUN git clone https://github.com/ErikUPV/ZipVoice-CA.git /opt/zipvoice && git -C /opt/zipvoice checkout 5ba80c78b0c854497fec14a316b03746355e754f
# Register the NVTX library shipped by PyTorch's pinned wheel with the dynamic linker.
# Hold the base image's torch 2.5.1 (k2 ABI) and skip evaluation-only packages (pyannote.audio,
# funasr, s3prl, transformers, jiwer): they are not used by training and would upgrade torch.
RUN printf 'torch==2.5.1\ntorchaudio==2.5.1\n' > /etc/pip-torch.txt \
 && grep -vE '^(torch|torchaudio|s3prl|pyannote\.audio|funasr|transformers|jiwer)([=<> ]|$)' /opt/zipvoice/requirements_zipvoice.txt > /tmp/requirements-train.txt \
 && pip install --no-cache-dir -c /etc/pip-torch.txt -r /tmp/requirements-train.txt runpod==1.7.9 requests==2.32.5 \
 && pip install --no-cache-dir -c /etc/pip-torch.txt k2==1.24.4.dev20250208+cuda12.1.torch2.5.1 -f https://k2-fsa.github.io/k2/cuda.html \
 && pip install --no-cache-dir --upgrade -c /etc/pip-torch.txt ninja==1.11.1.2 \
 && ninja --version && pip check \
 && python -c "from importlib.metadata import distribution; from pathlib import Path; lib=Path(distribution('nvidia-nvtx-cu12').locate_file('nvidia/nvtx/lib/libnvToolsExt.so.1')); assert lib.is_file(),lib; Path('/etc/ld.so.conf.d/zipvoice-nvtx.conf').write_text(str(lib.parent)+'\\n')" \
 && ldconfig \
 && python -c "import torch, k2, lhotse, tensorboard; assert torch.__version__.startswith('2.5.1'), torch.__version__" \
 && cd /opt/zipvoice && python -m zipvoice.bin.train_zipvoice --help >/dev/null
# Fail the build if the recipe no longer exposes the expected stages.
RUN grep -oE "zipvoice\.bin\.(train_zipvoice[a-z_]*|prepare_dataset|prepare_tokens|compute_fbank|generate_averaged_model)" /opt/zipvoice/egs/zipvoice/run_finetune.sh | sort -u | tee /opt/recipe-modules.txt && test "$(wc -l < /opt/recipe-modules.txt)" -ge 5
COPY gpu-workers/zipvoice-finetune/handler.py /app/handler.py
RUN useradd --create-home --uid 10011 studio && chown -R studio:studio /opt/zipvoice
ENV HOME=/home/studio HF_HOME=/home/studio/.cache/huggingface
USER studio
WORKDIR /opt/zipvoice
CMD ["python", "-u", "/app/handler.py"]
