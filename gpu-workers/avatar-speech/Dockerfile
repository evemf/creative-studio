# Extend an operator-built immutable runtime with the selected pinned model installed.
ARG AVATAR_RUNTIME_IMAGE
FROM ${AVATAR_RUNTIME_IMAGE}
COPY gpu-workers/avatar-speech/handler.py /app/handler.py
RUN test -x /opt/avatar-model/.venv/bin/python && /opt/avatar-model/.venv/bin/python -c "import runpod, torch, PIL" && ffmpeg -version >/dev/null
ENV STUDIO_AVATAR_REPO=/opt/avatar-model STUDIO_AVATAR_WEIGHTS=/models/avatar HF_HUB_OFFLINE=1 TRANSFORMERS_OFFLINE=1
# Same image outside RunPod: python -u /opt/eveliax/gateway.py (see gpu-workers/gateway/README.md)
COPY gpu-workers/gateway/gateway.py /opt/eveliax/gateway.py
WORKDIR /app
USER 10001:10001
CMD ["/opt/avatar-model/.venv/bin/python","-u","/app/handler.py"]
