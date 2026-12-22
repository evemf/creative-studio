# Scene Motion — private object animation

This service shares the existing eveliax-ai Docker network. No ports are published, no
GPU is rented and no provider API is invoked by the CPU service. It runs one expensive
operation at a time, with 4 CPU and 6 GiB container limits. The SAM 2.1 Tiny checkpoint
is downloaded at build time; its code revision is pinned. The health endpoint verifies
service availability and checkpoint presence, not successful model inference.

## Deployment

From an authenticated checkout on WSL, fetch the branch and transfer just the service
directory to Contabo (replace HOST with your usual SSH host):

```sh
git fetch origin
git archive --format=tar origin/develop deployment/scene-motion | gzip > /tmp/scene-motion.tar.gz
scp /tmp/scene-motion.tar.gz emolina@HOST:~/
```

On Contabo:

```sh
mkdir -p ~/studio-services
tar -xzf ~/scene-motion.tar.gz -C ~/studio-services --strip-components=1
cd ~/studio-services/scene-motion
sudo bash install.sh
sudo docker compose ps
```

The installer creates a random token in .env if it does not exist. Keep that file
private. Read it locally with sudo cat .env and configure its value as
STUDIO_SCENE_MOTION_TOKEN in both Coolify apps. Do not paste the token into chat or
commit it. Redeploy each app on its branch; normal startup applies the scene project
migration. For a local runtime the service is disabled unless the token and network
are configured. No modification of existing production containers is necessary apart
from normal application deployment.

Open /scene-motion.php from Image Studio, Video Director or Reel. Select a brand and
an image in the library, then detect objects. A manual rectangle is available if SAM
does not find the desired object. Select layers and save the editable project, export
a transparent PNG or render independent translation/rotation to H264. Affine motion
is not neural animation. The result is a brand resource and can be opened in Reel.
Projects are isolated by tenant, brand, user and source resource.

## Regional neural video (optional, disabled by default)

This uses the existing authorized own ComfyUI gateway and media-generation queue,
not a new paid endpoint. It requires a compatible VACE checkpoint on hardware
already authorized for zero external billing. Do not enable these flags merely
because the CPU service works.

In the existing Coolify environment, after installing compatible weights in the
owned ComfyUI model directories, configure:
- STUDIO_COMFY_OWNED_CONFIRMED=1
- STUDIO_COMFY_NO_EXTERNAL_BILLING=1
- STUDIO_COMFY_URL and STUDIO_COMFY_TOKEN (existing gateway)
- STUDIO_WAN_ENCODER and STUDIO_WAN_VAE (Wan 2.1-compatible filenames)
- STUDIO_VACE_SMALL_UNET and/or STUDIO_VACE_LARGE_UNET (exact installed filenames)
- STUDIO_VACE_LICENSE_CONFIRMED=1 after license review
- STUDIO_VACE_OWNED_READY=1 after GPU and ComfyUI native node verification

Model source: https://huggingface.co/Comfy-Org/Wan_2.1_ComfyUI_repackaged
Native node documentation: https://docs.comfy.org/tutorials/video/wan/vace

The editor creates an RGBA conditioning reference with a dilated mask and fits the
entire source to a model canvas. The native VACE graph receives repeated control
images and masks, then composites decoded motion over the original outside the
editable region. Current profiles generate 49 frames at 16 fps, with 480x832,
832x480 or 640x640 canvas. The user must describe the desired motion. No automatic
semantic labeling or articulated motion guarantee is provided.

The central route selector requires mask-motion capability and self-hosted execution.
Read-only preflight checks actual native node and model catalogs, with a bounded
alternative search. A confirmed failed job can be retried on an alternate VACE
route; a queued, running or uncertain submission cannot be duplicated. Ordinary
Wan I2V and CPU affine animation are not silently substituted. The existing worker
runs technical and local-motion QA; aesthetics still require human review.

## Validation

The installer runs offline service regression tests; PHP routing tests include the
VACE graph and failover contract. Real SAM inference and VACE inference on the
target hardware must be validated by the operator. Inspect both app workers and
their existing cost/health controls. No model is downloaded to WSL in the transfer
procedure.
