# Offline pronunciation evaluation (not part of the speech service image).
# Phoneme recogniser: facebook/wav2vec2-xlsr-53-espeak-cv-ft (Apache-2.0), CPU only.
FROM python:3.12-slim-bookworm
ENV PIP_NO_CACHE_DIR=1 HF_HOME=/models/.hf HF_HUB_DISABLE_TELEMETRY=1
RUN pip install --index-url https://download.pytorch.org/whl/cpu torch==2.5.1 \
 && pip install transformers==4.46.3 soundfile==0.12.1 numpy==2.1.3
COPY phonemes.py /app/phonemes.py
WORKDIR /app
ENTRYPOINT ["python", "/app/phonemes.py"]
