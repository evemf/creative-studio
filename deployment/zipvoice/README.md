# Estudi de veu catalana (ZipVoice-CA)

Experimental CPU-only service, isolated from the existing Piper/Whisper service.
The web studio is public/catalan-voice.php (authenticated administrator only).
Recording, waveform, trim, gain, clipping check, guided corpus and WAV export use native
browser APIs. Reference synthesis uses the upstream Catalan checkpoint with eSpeak ca and Vocos.
It is zero-shot cloning, not fine-tuning. No RunPod or paid inference API is used.

## Deployment — on existing authorized Contabo host only
Do not run on the laptop unless there is enough storage and RAM.
This service is not automatically deployed. Check available resources first (5 GB RAM cap,
2 CPU cores; build and model storage require additional disk). Model checkpoint ~491 MB,
dependencies may take several GB. The dependency build and real CPU speed are not verified.
Review model and dependency licences before commercial use.

```bash
bash deployment/zipvoice/install.sh
```
The setup profile provisions the same model volume used by the read-only runtime. Keep .env private and out of Git. Configure the application
container on the same Docker network with STUDIO_ZIPVOICE_URL=http://eveliax-zipvoice:8000
and STUDIO_ZIPVOICE_TOKEN equal to the secret in .env. Do not expose port 8000 publicly.

Open Veus → La meva veu en català. Record a clean reference of your own voice,
listen and save, select it, enter unseen Catalan text and generate. Verify output in the
brand library. A configured service is not proof of working inference. Review pronunciation
and timbre on held-out texts. Record different takes and export the private corpus.
Use gpu-workers/catalan/prepare.py to prepare dataset partitions. Actual weight adaptation,
training execution, version registry and agent automation are not implemented in this change.
Never upload voice samples to public model repositories.

Sources: https://huggingface.co/ebellob/ZipVoice-CA (Apache-2.0);
https://github.com/ErikUPV/ZipVoice-CA (pinned source);
https://huggingface.co/charactr/vocos-mel-24khz (MIT).

Real acceptance: from the running worker, copy an authorized reference to its private /tmp, then run `python /app/acceptance.py /tmp/reference.wav 'Exact transcription' --output /tmp/acceptance.wav` using `docker compose exec`. Copy the output for listening and delete both private temporary files. This is not a training test.

## CPU resource profile
The image installs the official pinned k2 CPU wheel for Python 3.11 / torch 2.6.0 and requires real CPU Swoosh activation checks at build time. Do not replace the live image if the build fails. The runtime keeps a single inference slot, bounds threads by the cgroup CPU quota, limits batch duration (25 s by default), keeps 25 sampling steps, and stops inference at 90% of the finite cgroup working-set limit (best effort, not a guarantee against OOM). Docker's 5 GiB hard memory limit remains. CPU quota and threads default to 2; benchmark before raising both. Model weights stay read-only and no personal corpus is modified. Rebuild only the zipvoice service to reuse the existing model volume; do not run the provision profile unless model files are missing. Actual synthesis quality and peak memory must be checked on the authorized host.

## Updating an existing service (PCM audio fix, 2026-12-20)

The web app deployment does **not** rebuild this independent service. On the existing
Contabo checkout that owns the running Compose project, after receiving the validated
release, run:

```bash
sudo bash deployment/zipvoice/upgrade.sh
```

This checks for the existing project and private .env, preserves the old local image,
builds only ZipVoice, runs offline regression tests, then recreates just its service
using the current model volumes. It restores the previous image if authenticated
readiness fails. It never runs the provision profile or trains a model. The new
authenticated health response must advertise `audio_protocol: pcm-v1`. Run the Ona,
Pau and ZipVoice model evaluations in the platform afterwards; readiness is not proof
of successful inference. The evaluation uses synthetic text, not a customer's recording.

The PCM fix converts the model's float WAV to 24 kHz mono signed 16-bit PCM, validates
signal and duration, and retains fixed stage-specific error codes. The CPU profile
remains unchanged. The previous branch's real acceptance passed all three engines;
Ona/Pau did not yet meet the strict 5% WER quality bar, and ZipVoice CPU generation
was much slower than real time. Do not mark the deployed engines verified on that
historical evidence alone.
