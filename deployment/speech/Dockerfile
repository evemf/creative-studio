# Creative Studio speech service: CPU only (Contabo). Piper TTS + faster-whisper.
FROM python:3.12-slim-bookworm
ENV PYTHONUNBUFFERED=1 PIP_NO_CACHE_DIR=1 MODELS_DIR=/models HF_HOME=/models/.hf HF_HUB_DISABLE_TELEMETRY=1 HF_HUB_DISABLE_XET=1
RUN apt-get update && apt-get install -y --no-install-recommends ffmpeg ca-certificates && rm -rf /var/lib/apt/lists/* \
    && useradd --system --uid 10010 --home /app speech && mkdir -p /models && chown speech /models
WORKDIR /app
COPY requirements.txt .
RUN pip install -r requirements.txt
COPY speech_slots.py test_speech_slots.py models.py server.py voice_profiles.py voice_quality.py test_voice_quality.py test_contract.py benchmark_catalan.py benchmark_repair.py test_voice_profiles.py test_matxa_text.py catalan_pronunciation.py test_catalan_pronunciation.py ./
COPY matxa_text ./matxa_text
USER speech
EXPOSE 8000
HEALTHCHECK --interval=60s --timeout=10s --start-period=120s CMD python -c "import urllib.request;urllib.request.urlopen('http://127.0.0.1:8000/health',timeout=8)"
CMD ["uvicorn", "server:app", "--host", "0.0.0.0", "--port", "8000", "--workers", "1", "--no-server-header"]
