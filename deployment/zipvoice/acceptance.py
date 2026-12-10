"""Run a real Catalan synthesis through the private worker, validate the actual WAV.
Run inside the application network or worker; pass a locally accessible authorized reference."""
import argparse, base64, json, os, pathlib, urllib.request, uuid, wave, io
p=argparse.ArgumentParser()
p.add_argument("reference",type=pathlib.Path)
p.add_argument("transcript")
p.add_argument("--text",default="Avui us explicaré una història que encara no heu sentit mai.")
p.add_argument("--output",type=pathlib.Path,default=pathlib.Path("zipvoice-acceptance.wav"))
p.add_argument("--url",default="http://127.0.0.1:8000")
a=p.parse_args()
token=os.environ.get("ZIPVOICE_TOKEN") or os.environ.get("STUDIO_ZIPVOICE_TOKEN")
if not token: p.error("missing token")
if a.url not in ("http://127.0.0.1:8000","http://eveliax-zipvoice:8000"): p.error("private URL required")
if not a.reference.is_file() or a.reference.stat().st_size>5*1024*1024: p.error("invalid reference")
boundary=uuid.uuid4().hex
parts=[]
for name,value in (("text",a.text),("prompt_text",a.transcript)):
    parts.append(f'--{boundary}\r\nContent-Disposition: form-data; name="{name}"\r\n\r\n'.encode()+value.encode()+b"\r\n")
parts.append(f'--{boundary}\r\nContent-Disposition: form-data; name="file"; filename="reference"\r\nContent-Type: application/octet-stream\r\n\r\n'.encode()+a.reference.read_bytes()+b"\r\n")
parts.append(f"--{boundary}--\r\n".encode())
req=urllib.request.Request(a.url+"/clone",data=b"".join(parts),headers={"Authorization":"Bearer "+token,"Content-Type":"multipart/form-data; boundary="+boundary})
with urllib.request.urlopen(req,timeout=300) as r:
    raw=r.read(30*1024*1024)
result=json.loads(raw)
audio=base64.b64decode(result["audio_b64"],validate=True)
with wave.open(io.BytesIO(audio)) as w:
    n,rate=w.getnframes(),w.getframerate()
    pcm=w.readframes(n)
    if n/rate<0.1 or not any(pcm): raise RuntimeError("empty or silent audio")
if result["model"]!="ebellob/ZipVoice-CA": raise RuntimeError("unexpected engine")
fd=os.open(a.output,os.O_WRONLY|os.O_CREAT|os.O_EXCL,0o600)
with os.fdopen(fd,"wb") as f: f.write(audio)
print(json.dumps({"inference":"passed","engine":result["model"],"seconds":round(n/rate,2),"sample_rate":rate,"file":str(a.output)},ensure_ascii=False))
print("Listen to the result to validate Catalan pronunciation and speaker similarity.")
