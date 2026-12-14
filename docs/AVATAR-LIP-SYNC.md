# Avatar speech animation

The private avatar flow accepts a previously generated Wan motion clip plus a short voice recording. MuseTalk v1.5 runs on a separate RunPod endpoint (capability lip_sync) with the normal spending guard. Consent and file hashes are checked before sending. The result is checked for a matching audio waveform and duration, and marked for visual identity and lip-sync review. Waveform correlation does not measure mouth alignment.

Deployment requires a dedicated GPU image with upstream runtime pinned to https://github.com/TMElyralab/MuseTalk/tree/c7513c27150a86d8c11222a5058940269fd06196 and cached v1.5 weights, FFmpeg and RunPod SDK. Follow upstream install and weight documentation. The upstream README allows commercial use of its trained model and MIT code but calls for review of third-party models and HDTF commercialization rights. Complete that review and document it before enabling STUDIO_MUSETALK_COMMERCIAL_APPROVED=1 in Coolify and MUSETALK_COMMERCIAL_APPROVED=1 in the GPU worker.

Register a separate endpoint, verify tariff, grant and budget. Test a consenting identity and a 1.5–5 s locution shorter than the source clip. Review facial identity, viseme timing, motion and artifacts visually. Contract tests alone do not establish readiness.
