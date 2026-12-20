# Catalan voice recovery — 2026-12-20

Base: ff42c79. Selectively recovered voice changes from fix/library-semantic-recovery-1218
(4ad466b) without importing its obsolete library/access-control code.

Evidence from GitHub Actions run 50277319257 (2026-12-18):
- CPU voice job 155074430484 succeeded with real models: Ona WER 7.7%, Pau 12.8%,
  ZipVoice synthetic reference WER 0.0%, 4.9 seconds of audio (RTF 16.16).
  The 25% technical threshold passed; Ona and Pau did not pass the unchanged 5%
  product threshold. This does not measure speaker similarity or performance on Contabo.
- Earlier job 155039708748 failed ZipVoice at HTTP 502 "audio decoding failed".
- Fine-tune image job 155074430063 failed importing k2 because libnvToolsExt.so.1
  was not discoverable; pip check and the pinned Ninja upgrade had succeeded.

Restored PCM normalization, separate real voice evaluator steps and corrected build
context. Added rejection of silent reference, accurate HTTP status and fixed
reference/output error codes, longer evaluator timeout consistent with runtime
limits, and an HTTP regression using real FFmpeg with mocked model execution.
The first repair registered NVTX, then CI run 50564581448 exposed another missing
shared library (libnvrtc.so.12). Register all the installed PyTorch CUDA wheel library
directories in the dynamic linker, checking both expected runtime libraries.
The full image build and training entry-point checks must pass before release.
No GPU training or paid inference is involved.

The production CPU services are outside the web app Coolify Compose file. Rebuild
the existing ZipVoice service separately using deployment/zipvoice/upgrade.sh
after source release validation; this preserves tokens, model volumes and the
personal corpus. Run real synthetic evaluations on both deployments afterwards.
Do not infer model readiness from a healthy application deployment or from prior
CI. Keep the four gpu-* refs; the repository's manual GPU image workflow builds
from develop/main and uses immutable SHA tags. Check any external RunPod branch
tracking before moving those refs or publishing images.

Local Python/FFmpeg tests and YAML/shell syntax checks passed before publication.
The complete PHP, database and real neural acceptance remain subject to fresh CI.
