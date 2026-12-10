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
