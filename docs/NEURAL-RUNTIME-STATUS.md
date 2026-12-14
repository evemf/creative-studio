# Two independent neural deployment paths

Creative Studio uses ComfyUI inside the existing RunPod Serverless video worker (Wan 2.2). It does not need STUDIO_COMFY_URL, an owned GPU or a gateway. The optional owned ComfyUI route is independent; do not enable owned or no-billing confirmations for rented GPUs.

After redeploying the configured Git application (not restarting the previous container), run `php bin/health.php --deployment --neural` in the web container. It reports commit/branch, code fingerprint, worker and DB, the optional owned route and actual RunPod endpoint configuration, health and pricing blockers. Zero ready workers with min=0 is not proof of no GPU capacity. HTTP 200 is not inference evidence. The command is read-only and submits no jobs.

The worker now validates the native node and model catalog against each requested workflow before posting it to ComfyUI, within an already authorized job. It reports missing loaders or weights explicitly. The tests use a fake local service and no GPU. Existing economic gates are unchanged.

Deploy the web/worker source branches separately from the RunPod GPU worker build. The `gpu-video` branch is the release source for the latter. Verify the RunPod build state before acceptance. No extra endpoint, permanent GPU or model download is needed merely to remove the optional gateway warning.
