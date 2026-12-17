"""Install verified, revision-pinned model files into an existing GPU model volume.
Default is metadata-only planning; --apply is explicit and never provisions compute.
No credentials are read from the application or printed.
"""
import argparse
import hashlib
import json
import re
import shutil
import subprocess
import requests
from pathlib import Path

WAN = ("Comfy-Org/Wan-2.2", "229712f1802576fd9040782c51a881a501090a19")
QWEN_EDIT = ("Comfy-Org/Qwen-Image-Edit", "7880a91affc171a1173af2d8e9db4b993b6f35e0")
QWEN_BASE = ("Comfy-Org/Qwen-Image", "b8f0a47470ec2a0724d6267ca696235e441baa5d")
COMMON_WAN = [(WAN,"text_encoders/umt5_xxl_fp8_e4m3fn_scaled.safetensors"),(WAN,"vae/wan_2.1_vae.safetensors")]
GROUPS = {
    "wan-i2v": COMMON_WAN + [(WAN,f"diffusion_models/wan2.2_i2v_{x}_noise_14B_fp8_scaled.safetensors") for x in ("high","low")],
    "wan-t2v": COMMON_WAN + [(WAN,f"diffusion_models/wan2.2_t2v_{x}_noise_14B_fp8_scaled.safetensors") for x in ("high","low")],
    "qwen-edit": [(QWEN_EDIT,"diffusion_models/qwen_image_edit_2511_fp8mixed.safetensors"),(QWEN_BASE,"text_encoders/qwen_2.5_vl_7b_fp8_scaled.safetensors"),(QWEN_BASE,"vae/qwen_image_vae.safetensors")],
}
def digest(path):
    h=hashlib.sha256()
    with path.open("rb") as stream:
        for chunk in iter(lambda:stream.read(8*1024*1024),b""): h.update(chunk)
    return h.hexdigest()
def metadata(repo,revision):
    if (repo,revision) not in (WAN,QWEN_EDIT,QWEN_BASE):raise ValueError("unapproved model revision")
    with requests.Session() as session:
        session.trust_env=False
        with session.get(f"https://huggingface.co/api/models/{repo}/revision/{revision}?blobs=true",timeout=(10,30),allow_redirects=False,stream=True) as response:
            if response.status_code!=200:raise RuntimeError("model metadata unavailable")
            raw=response.raw.read(8*1024*1024+1,decode_content=True)
            if len(raw)>8*1024*1024:raise RuntimeError("metadata too large")
            data=json.loads(raw)
    if data.get("sha")!=revision: raise RuntimeError("Revision mismatch")
    return {x["rfilename"]:x for x in data["siblings"]}
def plan(groups,root):
    result=[];cache={}
    for (repo,rev),name in dict.fromkeys(entry for group in groups for entry in GROUPS[group]):
        key=(repo,rev)
        if key not in cache:cache[key]=metadata(repo,rev)
        relative="split_files/"+name
        f=cache[key].get(relative,{})
        lfs=f.get("lfs") or {}
        sha=lfs.get("sha256","");size=lfs.get("size",f.get("size",0))
        if not re.fullmatch(r"[a-f0-9]{64}",sha) or not isinstance(size,int) or size<1:raise RuntimeError("Unverified file: "+name)
        target=root/name
        if target.is_symlink() or target.resolve().parent!=target.parent.resolve():raise RuntimeError("Unsafe target")
        good=target.is_file() and target.stat().st_size==size and digest(target)==sha
        result.append((name,repo,rev,sha,size,good))
    return result
def main():
    p=argparse.ArgumentParser()
    p.add_argument("--models-dir",type=Path,required=True)
    p.add_argument("--group",choices=GROUPS,action="append",required=True)
    p.add_argument("--apply",action="store_true")
    args=p.parse_args()
    root=args.models_dir.resolve()
    if not root.is_dir():raise SystemExit("Use an existing remote model directory or mounted volume")
    if args.apply:
        # Refuse accidental execution on the laptop / CPU-only Contabo.
        gpu=subprocess.run(["nvidia-smi","-L"],capture_output=True,text=True,check=True)
        if not gpu.stdout.strip():raise SystemExit("No NVIDIA GPU detected")
    files=plan(args.group,root)
    needed=sum(size for _,_,_,_,size,good in files if not good)
    for name,repo,rev,sha,size,good in files:
        print(f"{'VERIFIED' if good else 'NEEDED'} {name} {size/1e9:.2f} GB {rev[:12]}")
    print(f"Required download: {needed/1e9:.2f} GB; available: {shutil.disk_usage(root).free/1e9:.2f} GB")
    if not args.apply:return
    if shutil.disk_usage(root).free < needed+5*1024**3:raise SystemExit("Insufficient free space including reserve")
    for name,repo,rev,sha,size,good in files:
        if good:continue
        target=root/name;target.parent.mkdir(parents=True,exist_ok=True)
        if target.is_symlink() or not target.resolve().is_relative_to(root):raise RuntimeError("Unsafe path")
        part=target.with_name(target.name+".part")
        if part.is_symlink():raise RuntimeError("Unsafe temporary path")
        url=f"https://huggingface.co/{repo}/resolve/{rev}/split_files/{name}"
        try:
            subprocess.run(["curl","--fail","--location","--retry","3","--proto","=https","--proto-redir","=https","--output",str(part),url],check=True)
            if part.stat().st_size!=size or digest(part)!=sha:raise RuntimeError("Checksum mismatch: "+name)
            part.replace(target)
        finally:
            part.unlink(missing_ok=True)
    print("All requested weights verified. GPU inference remains to be tested.")
if __name__=="__main__":main()
