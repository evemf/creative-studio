"""Dedicated Kandinsky 6 Lite worker. No custom workflows, downloads, URLs or shell input.
Run on an already provisioned GPU with the pinned upstream pipeline and cached weights.
"""
import base64
import json
import os
import re
import subprocess
import tempfile
from pathlib import Path

ENGINE="kandinsky6_lite_distill"
DEVICES={"rtx-4090","rtx-5090","rtx-pro-6000","h100","a100-80gb","rtx-5060-ti","rtx-5080"}
MAX_BYTES=18*1024*1024
def validate(data):
    if not isinstance(data,dict) or data.get("engine")!=ENGINE:raise ValueError("Invalid engine")
    prompt=data.get("prompt");seed=data.get("seed");images=data.get("images") or []
    if not isinstance(prompt,str) or not 3<=len(prompt.strip())<=2000 or "\x00" in prompt:raise ValueError("Invalid prompt")
    if type(seed) is not int or not 1<=seed<2147483647:raise ValueError("Invalid seed")
    if not isinstance(images,list) or len(images)>1:raise ValueError("Invalid references")
    image=None
    if images:
        item=images[0]
        if not isinstance(item,dict) or not re.fullmatch(r"studio-[a-f0-9]{32}\.(jpg|png)",str(item.get("name",""))):raise ValueError("Invalid reference name")
        raw=base64.b64decode(item.get("b64",""),validate=True)
        if not raw or len(raw)>12*1024*1024:raise ValueError("Invalid reference size")
        from PIL import Image
        import io
        with Image.open(io.BytesIO(raw)) as im:
            if im.format not in ("JPEG","PNG") or im.width*im.height>12_000_000:raise ValueError("Invalid reference format")
            image=im.convert("RGB")
    return prompt.strip(),seed,image
def command(executable,device,prompt,seed,out,image=None):
    if device not in DEVICES:raise ValueError("Unsupported GPU preset")
    # '--' prevents prompt text from being parsed as flags.
    args=[str(executable),"generate","--configs",device,"lite-distill","--out",str(out),"--height","864","--width","480","--seed",str(seed),"--no-progress"]
    if image is not None:args+=["--image",str(image)]
    return args+["--",prompt]
def run(data):
    prompt,seed,image=validate(data)
    root=Path("/opt/kandinsky-6").resolve()
    exe=Path("/opt/kandinsky-6/.venv/bin/kandy")
    if not exe.is_file() or not (root/".git").exists():raise RuntimeError("Pinned runtime not installed")
    actual=subprocess.check_output(["git","-C",str(root),"rev-parse","HEAD"],text=True,timeout=10).strip()
    if actual!="73b892b730885e02ab58fbf7fc5cb10b78e1e3da":raise RuntimeError("Runtime revision mismatch")
    # Environment can select only a compiled-in preset; the string is not an executable or a path.
    match os.environ.get("KANDINSKY_DEVICE","rtx-4090"):
        case "rtx-4090": device="rtx-4090"
        case "rtx-5090": device="rtx-5090"
        case "rtx-pro-6000": device="rtx-pro-6000"
        case "h100": device="h100"
        case "a100-80gb": device="a100-80gb"
        case "rtx-5060-ti": device="rtx-5060-ti"
        case "rtx-5080": device="rtx-5080"
        case _: raise ValueError("Unsupported GPU preset")
    child_env={"PATH":"/usr/local/bin:/usr/bin:/bin","HOME":"/tmp","HF_HUB_OFFLINE":"1","TRANSFORMERS_OFFLINE":"1","HF_HOME":"/opt/kandinsky-6/.cache/huggingface"}
    with tempfile.TemporaryDirectory(prefix="studio-av-") as tmp:
        tmp=Path(tmp);ref=None
        if image is not None:ref=tmp/"reference.png";image.save(ref)
        raw=tmp/"generated.mp4";out=tmp/"result.mp4"
        subprocess.run(command(exe,device,prompt,seed,raw,ref),cwd=root,env=child_env,shell=False,check=True,timeout=780,stdout=subprocess.DEVNULL,stderr=subprocess.DEVNULL)
        if not raw.is_file() or raw.stat().st_size==0:raise RuntimeError("No generated video")
        subprocess.run(["ffmpeg","-nostdin","-hide_banner","-loglevel","error","-y","-protocol_whitelist","file,pipe","-i",str(raw),"-map","0:v:0","-map","0:a:0","-c:v","libx264","-pix_fmt","yuv420p","-r","24","-c:a","aac","-b:a","160k","-movflags","+faststart",str(out)],check=True,timeout=90,stdout=subprocess.DEVNULL,stderr=subprocess.DEVNULL)
        probe=json.loads(subprocess.check_output(["ffprobe","-v","error","-show_streams","-show_format","-of","json",str(out)],timeout=15))
        v=next((x for x in probe["streams"] if x.get("codec_type")=="video"),{})
        a=next((x for x in probe["streams"] if x.get("codec_type")=="audio"),{})
        if (v.get("width"),v.get("height"))!=(480,864) or a.get("codec_name")!="aac" or not 4.7<=float(probe["format"]["duration"])<=5.4:raise RuntimeError("Invalid audiovisual output")
        if not 1000<=out.stat().st_size<=MAX_BYTES:raise RuntimeError("Output size invalid")
        return {"engine":ENGINE,"files":[{"filename":"kandinsky.mp4","mime":"video/mp4","bytes":out.stat().st_size,"b64":base64.b64encode(out.read_bytes()).decode()}]}
def handler(job):
    try:return run(job.get("input") or {})
    except (ValueError,TypeError):return {"error":"Invalid audiovisual request"}
    except Exception:return {"error":"Kandinsky generation failed; check the pinned runtime and GPU logs"}
if __name__=="__main__":
    import runpod
    runpod.serverless.start({"handler":handler})
