# GPU worker releases (RunPod)
The application stays on develop / main / production. Never point a RunPod endpoint at any of those branches.
Each worker has its own deliberately released branch:

| Endpoint | Branch | Dockerfile path |
|---|---|---|
| Eveliax Voice | gpu-voice | gpu-workers/voice/Dockerfile |
| Eveliax Video | gpu-video | gpu-workers/comfyui/Dockerfile |
| Eveliax Music | gpu-music | gpu-workers/audio/Dockerfile.music |
| Eveliax SFX | gpu-sfx | gpu-workers/audio/Dockerfile.sfx |

The branches start from a known application snapshot and are advanced only when the corresponding runtime files change.
RunPod may rebuild on a branch update; changes to PHP, CSS, documentation or other workers must not advance this branch.
The root repository is the build context for all four Dockerfiles.
From an updated clone:

```bash
bash bin/gpu-release.sh voice             # check only
bash bin/gpu-release.sh voice --publish   # explicit release after review
```

Use video/music/sfx instead of voice as appropriate. Shared audio runtime changes may require both releases.
No force-push, no provider API calls or GPU jobs from this script. If the endpoint is still tied to develop, change its repository branch in RunPod first (or migrate to a new endpoint if editing is unsupported). Keep the old endpoint until the new one is validated. Preserve zero active workers and SpendGuard approvals.
For video the default Dockerfile is the volume-based build; the weights must be provisioned before execution, or build with BAKE_MODELS=1 as described in gpu-workers/comfyui/README.md. Do not deploy paid storage without explicit approval.
