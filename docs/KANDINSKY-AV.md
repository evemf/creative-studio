# Kandinsky 6 Lite: joint video/audio generation

Dedicated endpoint capability `video_av`, never the existing Wan `video` endpoint. The adapter sends one native audiovisual generation request, and the result must contain H.264 video at 480×864 and AAC audio, about five seconds. The audio-stream check does not prove semantic synchronization or realism.

Upstream runtime pinned to https://github.com/kandinskylab/kandinsky-6/tree/73b892b730885e02ab58fbf7fc5cb10b78e1e3da (MIT). Requires an authorized NVIDIA GPU host, CUDA 13 toolkit, uv, just, Git, ffmpeg and ffprobe. Use a persistent model directory, explicitly review all upstream weights/dependency licenses and costs, and run `gpu-workers/kandinsky/install.sh --apply` on that host. Use the resulting pre-provisioned runtime with `gpu-workers/kandinsky/handler.py` in a dedicated RunPod worker image. No automatic provisioning, image build or model download during a request. Image publication and actual endpoint deployment remain required.

Register the endpoint as Vídeo con sonido (Kandinsky), verify its tariff and account ceiling, authorize the client-specific request and execute the synthetic test in Centro de modelos. Existing SpendGuard rules apply. This route does not replace Wan, does not submit automatically and does not animate a registered private avatar.

Contract tests are offline. Real inference, visual quality, audible sound and synchronization must be reviewed on the deployed endpoint.
