# Advanced neural workflows

Native ComfyUI routes, no commercial partner nodes or paid API calls. Only operator-owned infrastructure with explicit no-external-billing confirmation.

- Wan 2.2 A14B I2V/T2V: high and low noise experts, 720×1280, 81 frames, 16 fps. Official model weights Apache-2.0. Use the Wan 2.1 VAE and matching UMT5 encoder; separate high/low files for each mode.
- Qwen Image Edit 2511: Apache-2.0 weights, single reference, instruction editing. Native Qwen edit nodes, no Lightning LoRA or unverified dependencies. Input aspect ratio retained approximately.
- Existing Wan 5B, SDXL, FLUX and editing routes remain unchanged.

Sources: https://huggingface.co/Wan-AI/Wan2.2-I2V-A14B ; https://huggingface.co/Wan-AI/Wan2.2-T2V-A14B ; https://huggingface.co/Qwen/Qwen-Image-Edit-2511 ; https://comfy.org/hub/workflows/wan-2-2-14b-image-to-video-8c7511104c80/

Deployment: configure existing STUDIO_COMFY_* gateway variables, then the STUDIO_WAN_A14B_* and STUDIO_QWEN_EDIT_* variables in compose.coolify.yml. The READY and LICENSE_CONFIRMED flags default to 0; enable only with installed, revision-pinned weights and authorized hardware. Use media_neural_preflight() for required native nodes/model files, then a real inference test before offering a route to customers. The contract test is offline; it is not GPU acceptance.

No automatic download or RunPod submission. Kandinsky, LongCat, MuseTalk dependencies and third-party creative applications require independent acceptance and integration, not merely an entry in the model catalog.
