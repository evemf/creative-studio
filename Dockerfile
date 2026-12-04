FROM python:3.12-slim
ENV PYTHONDONTWRITEBYTECODE=1 PYTHONUNBUFFERED=1
RUN apt-get update && apt-get install -y --no-install-recommends ffmpeg fonts-dejavu-core espeak-ng && rm -rf /var/lib/apt/lists/*
WORKDIR /app
COPY requirements.txt ./
RUN pip install --no-cache-dir -r requirements.txt
RUN pip install --no-cache-dir piper-tts==1.3.0
COPY . .
RUN mkdir -p /data
EXPOSE 8095
CMD ["uvicorn", "studio.main:app", "--host", "0.0.0.0", "--port", "8095", "--proxy-headers"]
