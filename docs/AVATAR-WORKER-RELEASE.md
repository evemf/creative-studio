# Releasing audio-driven avatar workers

## Cheapest useful route
EchoMimicV3 Flash is the default candidate for a dedicated 24 GiB GPU worker (upstream advertises ~12 GiB; real Catalan performance and memory still need testing). Wan 2.2 S2V 14B is an optional premium route, not a cheap fallback. MuseTalk preserves an existing video performance rather than generating body motion. Do not equate either route with the other.

The pinned source and released weights for EchoMimic and Wan-Fun are Apache-2.0; review every bundled dependency and the Chinese Wav2Vec encoder before commercial release. The MuseTalk NOTICE identifies HDTF commercialization questions: obtain and retain the relevant clearance before shipping that route to customers. The model weights' MIT declaration alone is not the full review.

## Build and publish without paid GPU
Use a remote Docker builder with sufficient disk and registry credentials, not WSL. Prepare the approved official weights directory, recording upstream revisions, notices and SHA256SUMS. The Echo directory must contain the Flash transformer under transformer/, the full official Wan-Fun model under Wan2.1-Fun-V1.1-1.3B-InP/, and the reviewed audio encoder under chinese-wav2vec2-base/. MuseTalk layout is documented in its Dockerfile. No arbitrary downloads, unreviewed pickle files or customer recordings in these contexts.

    bash bin/avatar-worker-release.sh echo /absolute/approved-echo-weights ghcr.io/evemf/creative-studio
    bash bin/avatar-worker-release.sh musetalk /absolute/approved-musetalk-weights ghcr.io/evemf/creative-studio

The default is validation only. Add --publish to build and push after reviewing registry charges. The build performs dependency/import checks and validates the model checksum manifest. It is not a GPU test. Publish only private images if third-party redistribution rights are incomplete; private access does not override licensing.

## RunPod deployment
Create dedicated Serverless queue endpoints from the immutable image digests. Minimum workers 0, maximum 1, one GPU per worker, short idle timeout (5 s), allow a realistic initialization timeout for the image size. Start with a compatible 24 GiB Ampere/Ada GPU for Echo. Do not provision Wan S2V's higher-cost 80 GB route unless explicitly approved. No paid warmup or auto retry. Register the actual endpoint IDs under speech_video and lip_sync, verify tariff, account ceiling, and per-client spend grants. For MuseTalk set MUSETALK_COMMERCIAL_APPROVED=1 in its worker only after clearance. For Echo set STUDIO_AVATAR_ENGINE=echo in its worker (image default).

Coolify shared web/worker configuration: STUDIO_AVATAR_SPEECH_MODEL=echo; STUDIO_AVATAR_SPEECH_ENDPOINT=actual endpoint ID. STUDIO_AVATAR_SPEECH_COMMERCIAL_APPROVED and STUDIO_MUSETALK_COMMERCIAL_APPROVED must remain 0 until rights are cleared. STUDIO_AVATAR_SPEECH_RUNTIME_CONFIRMED remains 0 until real acceptance. Existing budget gates are not disabled by these variables.

Validate transport and health first, then an explicitly authorized 3-second synthetic or consenting Catalan sample, followed by 8-second performance. Inspect motion, lip timing, original audio, duration, artifacts, VRAM and billed seconds. Use the existing acceptance and result-quality rules; do not mark a worker verified from Docker build or health alone. Do not send customer recordings before approval.

Both worker images can also run the existing authenticated GPU gateway on a separately authorized GPU provider instead of RunPod. Registry, storage, and GPU costs remain subject to approval.
