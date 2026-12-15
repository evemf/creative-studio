# GPU gateway (contract `eveliax-gpu/1`)

`gateway.py` serves any of our worker handlers (voice, comfyui/video, audio music/sfx,
avatar-speech) over authenticated HTTPS-fronted HTTP, with the same `/run`, `/status`
and `/cancel` semantics as RunPod Serverless. Creative Studio talks to it through
`GpuGateway` (`src/Gpu.php`, provider `gpu_gateway`), with the same spend rules as
RunPod: live SpendGuard ticket, unchanged verified tariff, quoted hard timeout.

It is copied into every worker image at `/opt/eveliax/gateway.py`; the image's default
command (RunPod) is unchanged. No extra Python packages are needed.

## Guarantees

- Bearer token (`GATEWAY_TOKEN`, 32+ characters), constant-time comparison.
- One job at a time per container; bounded queue (`GATEWAY_MAX_QUEUE`, HTTP 429 when full).
- `policy.executionTimeout` is mandatory. A job over its limit, or cancelled while running,
  has its process killed: GPU work stops at the quoted maximum.
- The handler is imported once in a persistent child process (models stay loaded).
- Bodies and headers are never logged.

## Run on an independent GPU server (Docker)

```sh
docker run -d --gpus all --restart unless-stopped -p 127.0.0.1:8000:8000 \
  -e GATEWAY_TOKEN="$(openssl rand -hex 32)" \
  --workdir /app --entrypoint python \
  ghcr.io/evemf/creative-studio/gpu-sfx@sha256:<digest> -u /opt/eveliax/gateway.py
```

Put it behind HTTPS (Caddy/Traefik) and register `https://<host>` in
Superadministración → Modelos → GPU bajo demanda with provider "Pasarela propia".
Store the same token as the `gpu_gateway` service (or `STUDIO_GPU_GATEWAY_TOKEN`).
For avatar-speech use `/opt/avatar-model/.venv/bin/python` as the entrypoint; for MuseTalk use `/opt/MuseTalk/.venv/bin/python`. Both images use /app as their working directory.

## Run on Modal or Beam

Both run a container image and expose a web port with per-second GPU billing and
scale-to-zero. Use the digest-pinned image from the **Publish GPU worker image**
workflow, start `python -u /opt/eveliax/gateway.py` on port 8000 with `GATEWAY_TOKEN`
as a secret, set at most one container and a short idle timeout, and enable the
platform's spending limit before registering the URL. Record that limit as the
`provider_hard_limit` evidence of the budget in `spend.php`.

## Before marking an engine operative

1. `php bin/health.php --neural` and **Probar conexión** (reads `/health`; no job).
2. Verified tariff and a monthly budget in `spend.php`.
3. One real generation from the product, its result stored in the brand library and
   listened to or watched. The CPU stand-in in `tests/fixtures/gpu-gateway` only proves
   the transport.

Tests: `python3 gpu-workers/gateway/test_gateway.py` (protocol, timeout, cancel) and
`php tests/integration/gpu_gateway.php` (queue → spend → gateway → library).
