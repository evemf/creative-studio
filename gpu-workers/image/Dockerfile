# Eveliax image worker (CPU). Reproducible: pinned base image and dependencies,
# models downloaded at build time and verified by SHA-256 (models.py).
# Hugging Face Space (SDK docker, hardware "CPU basic" = free) or any Docker host.
FROM python:3.13.1-slim-bookworm
ENV PYTHONDONTWRITEBYTECODE=1 PYTHONUNBUFFERED=1 MODEL_DIR=/models THREADS=2 WORKER_CONCURRENCY=1
RUN useradd -m -u 1000 worker && mkdir -p /models && chown worker /models
WORKDIR /app
COPY requirements.txt .
RUN pip install --no-cache-dir -r requirements.txt
COPY models.py server.py ./
USER worker
# Weights in the image: no download at request time; cold start only loads ONNX.
RUN python models.py
EXPOSE 7860
HEALTHCHECK --interval=60s --timeout=5s CMD python -c "import urllib.request;urllib.request.urlopen('http://127.0.0.1:7860/health',timeout=4)"
CMD ["uvicorn", "server:app", "--host", "0.0.0.0", "--port", "7860", "--workers", "1"]
