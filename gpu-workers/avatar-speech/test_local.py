import base64
from pathlib import Path
import handler
def enc(b): return base64.b64encode(b).decode()
data = {"engine":"echo","prompt":"Person speaking","seed":1,"image":enc(b"image"),"audio":enc(b"audio")}
assert handler.validate(data,"echo")[0]=="Person speaking"
for bad in [dict(data,engine="wan"),dict(data,seed=True),dict(data,image="%%%"),dict(data,url="https://example.com")]:
    try: handler.validate(bad,"echo")
    except ValueError: pass
    else: raise AssertionError("invalid request admitted")
p=Path("/fixture")
args=handler.command("echo",p/"python",p,p/"weights","--extra-flag",1,p/"reference.jpg",p/"audio.wav",p/"reference_output.mp4",6.4)
assert "--prompt=--extra-flag" in args and args[args.index("--video_length")+1]=="161"
assert args[args.index("--num_inference_steps")+1]=="8"
args=handler.command("wan",p/"python",p,p/"weights","Natural",1,p/"reference.jpg",p/"audio.wav",p/"output.mp4",7)
assert args[args.index("--task")+1]=="s2v-14B" and "--enable_tts" not in args and "--use_prompt_extend" not in args
print("Audio-driven avatar worker contracts OK (no GPU)")

assert "crop=720:1280" in handler.portrait_filter((720,1280),(544,960))
assert "pad=720:1280" in handler.portrait_filter((1024,1280),(640,800))
try: handler.portrait_filter((720,1280),(768,768))
except RuntimeError: pass
else: raise AssertionError("vertical aspect drift admitted")
