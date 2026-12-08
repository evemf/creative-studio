"""Downloads model weights at build time (CPU is enough for downloading)."""
from huggingface_hub import snapshot_download

snapshot_download("hexgrad/Kokoro-82M")
snapshot_download("ResembleAI/chatterbox")
