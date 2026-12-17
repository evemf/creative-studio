# Neural recovery — 2026-12-16

## Text
Qwen3.5:2b and :0.8b are official Apache-2.0 variants. Download on the existing fixed-price server only using `sudo bash bin/prepare-local-language.sh --apply`; do not run on the laptop. After the application migration, execute `php bin/model-acceptance.php --group=text-fallback --actor=ADMIN_ID` in the web container. Neither fallback is eligible until its own acceptance passes, even if the global strict option is disabled. Normal tenant, model, quota, circuit-breaker and output validation remain in force. An OK probe is technical evidence only, not creative quality or Catalan accuracy. Keep the 9B excluded after a failed probe. Evaluate the 2B on real JSON drafts and Catalan before client onboarding.

## ZipVoice
Do not silently substitute the voice or send a private reference to an external provider. The current service is CPU-bound. On the existing host with adequate CPU/memory, benchmark an explicit profile of ZIPVOICE_CPUS=4, ZIPVOICE_THREADS=4, ZIPVOICE_STEPS=16, ZIPVOICE_TIMEOUT_SECONDS=255, preserving .env, model volume and personal checkpoints. Recreate only zipvoice with docker compose up -d --build --no-deps zipvoice from the deployed compose project. If the reduced steps degrade quality, use 25 and measure again; do not lower WER thresholds. Retain the single slot, 5 GiB hard memory cap and 90% guard. The PHP deadline stays 300 s. Do not mark the service ready until the same reference passes real synthesis, intelligibility and owner listening review.

A separate alternative under evaluation is BSC-LT/F5-CaTTS Small (158M), Open RAIL-M: https://huggingface.co/BSC-LT/F5-CaTTS. It is not a deployed fallback. Review use restrictions, checkpoint/vocabulary availability, the Catalan-specific no-pinyin inference path, vocoder license, and identity before integrating. Do not select generic F5-TTS weights with non-commercial terms.

## GPU capability release plan
| Capability | Branch | Runtime/build |
|---|---|---|
| speech_video | gpu-avatar | gpu-workers/avatar-speech/Dockerfile.echo (approved avatar_weights context) |
| lip_sync | gpu-lipsync | gpu-workers/musetalk/Dockerfile (approved musetalk_weights context) |
| video_av | gpu-video-av | gpu-workers/kandinsky/install.sh (pinned runtime + approved weights on CUDA 13 host) |
| voice_finetune | gpu-voice-finetune | gpu-workers/zipvoice-finetune/Dockerfile (root context) |

Use bin/gpu-release.sh <worker> for check only; --publish explicitly advances or creates its branch from production. RunPod may rebuild when branches change. A branch is not an endpoint. For named weight contexts use an operator-built immutable image, not a GitHub build missing those contexts. Kandinsky requires its supported GPU preset and upstream dependencies; audit licenses of every bundled component before enabling it. None of these routes may bypass consent, commercial approval, tariffs, budgets or real output validation. Do not claim native video audio from an FFmpeg mux. Keep the existing four endpoint IDs. No GPU work or new endpoint creation is performed by this change.
