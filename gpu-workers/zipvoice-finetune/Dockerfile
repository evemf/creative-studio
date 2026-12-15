# RunPod serverless worker: real fine-tuning of ZipVoice-CA on the owner's corpus.
# Pinned sources; the training module name is read from the pinned recipe at build time.
FROM pytorch/pytorch:2.5.1-cuda12.1-cudnn9-runtime
ENV PYTHONUNBUFFERED=1 HF_HUB_DISABLE_TELEMETRY=1
RUN apt-get update && apt-get install -y --no-install-recommends git ffmpeg espeak-ng libsndfile1 && rm -rf /var/lib/apt/lists/*
RUN git clone https://github.com/ErikUPV/ZipVoice-CA.git /opt/zipvoice && git -C /opt/zipvoice checkout 5ba80c78b0c854497fec14a316b03746355e754f
RUN pip install --no-cache-dir -r /opt/zipvoice/requirements_zipvoice.txt runpod==1.7.9 huggingface_hub \
 && pip install --no-cache-dir k2==1.24.4.dev20250208+cuda12.1.torch2.5.1 -f https://k2-fsa.github.io/k2/cuda.html
# Fail the build if the recipe no longer exposes the expected stages.
RUN grep -oE "zipvoice\.bin\.(train_zipvoice[a-z_]*|prepare_dataset|prepare_tokens|compute_fbank|generate_averaged_model)" /opt/zipvoice/egs/zipvoice/run_finetune.sh | sort -u | tee /opt/recipe-modules.txt && test "$(wc -l < /opt/recipe-modules.txt)" -ge 5
COPY handler.py /app/handler.py
RUN useradd --create-home --uid 10011 studio && chown -R studio:studio /opt/zipvoice
ENV HOME=/home/studio HF_HOME=/home/studio/.cache/huggingface
USER studio
WORKDIR /opt/zipvoice
CMD ["python", "-u", "/app/handler.py"]
