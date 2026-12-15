# Extend an operator-built immutable runtime with the selected pinned model installed.
ARG AVATAR_RUNTIME_IMAGE
FROM ${AVATAR_RUNTIME_IMAGE}
COPY gpu-workers/avatar-speech/handler.py /app/handler.py
RUN test -x /opt/avatar-model/.venv/bin/python && /opt/avatar-model/.venv/bin/python -c "import runpod, torch, PIL" && ffmpeg -version >/dev/null
ENV STUDIO_AVATAR_REPO=/opt/avatar-model STUDIO_AVATAR_WEIGHTS=/models/avatar HF_HUB_OFFLINE=1 TRANSFORMERS_OFFLINE=1
USER 10001:10001
CMD ["/opt/avatar-model/.venv/bin/python","-u","/app/handler.py"]
