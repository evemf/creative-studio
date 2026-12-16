# GPU worker releases

Preferred migration path: manually dispatch **Publish GPU worker image** on develop or main, select the worker, and use the resulting GHCR image digest in the provider's container configuration. The build does not start inference or provision a GPU. Registry storage and CI usage may incur charges; dispatch only with approved capacity. Private packages require provider-side registry credentials. Video still requires its documented model volume; the image alone is not proof of readiness.

Keep the existing endpoints and release branches until all four replacement images have passed real inference and no deployment refers to a release branch. Use the same digest for rollback or a compatible alternative host. A portable image is not a provider API adapter.

## Other GPU hosts

Every worker image also contains `/opt/eveliax/gateway.py`, so the same digest runs on Modal, Beam or an independent GPU server behind the `gpu_gateway` provider. See gpu-workers/gateway/README.md.

## Branch retirement checklist

The four release branches carry no commits of their own (all are contained in develop). Delete them only after, for each RunPod endpoint: its container source is a GHCR digest (not a GitHub branch), one real generation succeeded on that digest, and `php bin/health.php --neural` on the deployed app shows the endpoint healthy. Then: `git push origin --delete gpu-voice gpu-video gpu-music gpu-sfx`.

## Existing branch-based deployments (migration period)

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
bash bin/gpu-release.sh voice                       # check against production (default source)
bash bin/gpu-release.sh voice --check develop       # preview what develop would change
bash bin/gpu-release.sh voice --publish             # explicit fast-forward release after review
```

The source defaults to `production`, the validated application version, so an untested runtime change on
develop never rebuilds a RunPod endpoint. The inputs are read from the Dockerfile's own COPY/ADD lines in the
source commit (including the shared `gpu-workers/gateway/gateway.py`), so a newly copied file cannot be missed.

Use video/music/sfx instead of voice as appropriate. Shared audio runtime changes may require both releases.
No force-push, no provider API calls or GPU jobs from this script. If the endpoint is still tied to develop, change its repository branch in RunPod first (or migrate to a new endpoint if editing is unsupported). Keep the old endpoint until the new one is validated. Preserve zero active workers and SpendGuard approvals.
For video the default Dockerfile is the volume-based build; the weights must be provisioned before execution, or build with BAKE_MODELS=1 as described in gpu-workers/comfyui/README.md. Do not deploy paid storage without explicit approval.
