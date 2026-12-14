# Advanced GPU deployment and acceptance

Run the installer on an **existing authorized GPU machine**, not the Contabo CPU VPS or laptop. It does not create pods, allocate storage, change billing, or run inference.

```bash
python3 gpu-workers/comfyui/install_advanced.py --models-dir /comfyui/models --group wan-i2v --group qwen-edit
# Only after checking storage, licensing and existing compute authorization:
python3 gpu-workers/comfyui/install_advanced.py --models-dir /comfyui/models --group wan-i2v --group qwen-edit --apply
```

Files are pinned to specific official Comfy-Org revisions; metadata must provide a matching full revision, size and SHA-256. No download is performed if a required file cannot be verified. Select wan-t2v separately if required; storage is not allocated automatically.

Use the existing STUDIO_COMFY_* variables only for genuinely owned/no-external-billing infrastructure. RunPod is billable and must use its dedicated SpendGuard-protected job queue; never label a rented GPU as owned to bypass this policy.

After setting the appropriate existing model filenames and flags, verify from the deployed web container:

```bash
php bin/model-acceptance.php --probe-runpod --probe-neural
```

Preflight is read-only and verifies node/weight availability, not real inference. Existing GPU acceptance jobs must be explicitly quoted and authorized through the model center. Do not mark new models active until an actual output passes technical and visual review.
