"""Downloads pinned model weights at build time (no GPU needed)."""
import sys
from huggingface_hub import snapshot_download

engine, revision = sys.argv[1], sys.argv[2]
if engine == "sfx":
    snapshot_download("OpenMOSS-Team/MOSS-SoundEffect-v2.0", revision=revision, local_dir="/models/moss-sfx")
elif engine == "music":
    snapshot_download("ACE-Step/ACE-Step-v1-3.5B", revision=revision, local_dir="/models/ace-step")
else:
    raise SystemExit("unknown engine")
