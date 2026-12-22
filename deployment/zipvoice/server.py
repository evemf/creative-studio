"""Private CPU ZipVoice-CA inference service; never uses a paid API."""
import base64, hmac, logging, os, re, pathlib, subprocess, sys, tempfile, threading, wave
from fastapi import FastAPI, File, Form, Header, HTTPException, UploadFile
from runtime_limits import memory_snapshot, memory_pressure, run_bounded, MemoryPressure, cpu_threads
from audio_io import normalize_pcm, pcm_duration, reference_quality

app=FastAPI(docs_url=None,redoc_url=None,openapi_url=None)
TOKEN=os.environ.get("ZIPVOICE_TOKEN","")
ROOT=pathlib.Path("/models")
# Owner fine-tuned checkpoints, mounted read-only from the app's private voice storage.
PERSONAL=pathlib.Path("/personal")
CODE=pathlib.Path("/opt/zipvoice")
LOCK=threading.BoundedSemaphore(1)
THREADS=cpu_threads(int(os.environ.get("ZIPVOICE_THREADS","2")))
MAX_BATCH_SECONDS=max(25,min(40,int(os.environ.get("ZIPVOICE_BATCH_SECONDS","25"))))
STEPS=max(16,min(25,int(os.environ.get("ZIPVOICE_STEPS","25"))))
INFERENCE_TIMEOUT=max(240,min(540,int(os.environ.get("ZIPVOICE_TIMEOUT","480"))))

def authorized(value):
    if len(TOKEN)<32: raise HTTPException(503,"service token missing")
    if not value or not hmac.compare_digest(value,"Bearer "+TOKEN): raise HTTPException(401,"unauthorized")

def subprocess_failure(stderr):
    """Return a fixed diagnostic code, never log user speech, text or paths."""
    message = stderr.lower()
    for markers, code in (
        ((b"permission denied", b"read-only file system"), "filesystem_permissions"),
        ((b"out of memory", b"cannot allocate memory"), "memory"),
        ((b"no module named", b"importerror", b"cannot import name"), "dependency"),
        ((b"size mismatch", b"missing key(s)", b"unexpected key(s)"), "checkpoint_mismatch"),
        ((b"filenotfounderror", b"no such file or directory"), "missing_file"),
        ((b"tokenization", b"phonemiz"), "tokenizer"),
    ):
        if any(marker in message for marker in markers):
            return code
    return "subprocess_error"

def ready():
    return all((ROOT/f).is_file() for f in ("zipvoice_ca.pt","model.json","tokens.txt","vocos/config.yaml","vocos/pytorch_model.bin"))

@app.get("/health")
def health(authorization:str|None=Header(default=None)):
    authorized(authorization)
    if not ready(): raise HTTPException(503,"model files missing")
    return {"ok":True,"model":"ZipVoice-CA","language":"ca","mode":"reference cloning","threads":THREADS,"steps":STEPS,"max_batch_seconds":MAX_BATCH_SECONDS,"timeout_seconds":INFERENCE_TIMEOUT,"memory":memory_snapshot(),"inference_verified":False,"audio_format":"pcm_s16le/24000/mono","audio_protocol":"pcm-v1"}

@app.post("/clone")
def clone(text:str=Form(...),prompt_text:str=Form(...),file:UploadFile=File(...),checkpoint:str|None=Form(default=None),authorization:str|None=Header(default=None)):
    authorized(authorization)
    model_dir,ckpt=ROOT,"zipvoice_ca.pt"
    if checkpoint:
        if not re.fullmatch(r"[a-z0-9_.-]{1,80}\.pt",checkpoint) or (PERSONAL/checkpoint).is_symlink() or not (PERSONAL/checkpoint).is_file(): raise HTTPException(404,"checkpoint not available")
        model_dir,ckpt=PERSONAL,checkpoint
    text,prompt_text=text.strip(),prompt_text.strip()
    if not 3<=len(text)<=500 or not 1<=len(prompt_text)<=500 or any(ord(c)<32 and c not in "\n\t" for c in text+prompt_text):
        raise HTTPException(422,"invalid text")
    if not ready(): raise HTTPException(503,"model missing")
    if not LOCK.acquire(blocking=False): raise HTTPException(503,"busy")
    try:
        if memory_pressure(): raise HTTPException(503,"memory_pressure")
        with tempfile.TemporaryDirectory() as d:
            p=pathlib.Path(d); raw=p/"input"; ref=p/"ref.wav"; out=p/"output.wav"
            total=0
            with raw.open("wb") as f:
                while chunk:=file.file.read(65536):
                    total+=len(chunk)
                    if total>5*1024*1024: raise HTTPException(413,"reference too large")
                    f.write(chunk)
            stage="reference"
            try:
                normalize_pcm(raw,ref,21)
                duration=pcm_duration(ref, require_signal=True)
                if not 1<=duration<=20: raise HTTPException(422,"reference duration must be 1–20 seconds")
                quality=reference_quality(ref)
                if quality["rms_dbfs"] < -50:
                    raise HTTPException(422,"reference_too_quiet")
                if quality["clipped_fraction"] > 0.02:
                    raise HTTPException(422,"reference_clipped")
                cmd=[sys.executable,"-m","zipvoice.bin.infer_zipvoice","--model-name","zipvoice","--prompt-wav",str(ref),"--prompt-text",prompt_text,"--text",text,"--res-wav-path",str(out),"--model-dir",str(model_dir),"--checkpoint-name",ckpt,"--vocoder-path",str(ROOT/"vocos"),"--tokenizer","espeak","--lang","ca","--guidance-scale","1.0","--num-step",str(STEPS),"--num-thread",str(THREADS),"--max-duration",str(MAX_BATCH_SECONDS)]
                stage="inference"
                diagnostic=p/"inference.stderr"
                try:
                    with diagnostic.open("wb") as stream:
                        stats=run_bounded(cmd,cwd=CODE,timeout=INFERENCE_TIMEOUT,stderr=stream,env={**os.environ,"OMP_NUM_THREADS":str(THREADS),"MKL_NUM_THREADS":str(THREADS),"OPENBLAS_NUM_THREADS":str(THREADS),"NUMEXPR_NUM_THREADS":str(THREADS),"TOKENIZERS_PARALLELISM":"false"})
                    logging.info("ZipVoice completed: elapsed_seconds=%.2f peak_working_set_bytes=%s",stats["seconds"],stats["peak_bytes"])
                except subprocess.CalledProcessError as exc:
                    with diagnostic.open("rb") as stream:
                        stream.seek(max(0,diagnostic.stat().st_size-16384))
                        code=subprocess_failure(stream.read(16384))
                    logging.warning("ZipVoice inference failed (exit=%s, code=%s)",exc.returncode,code)
                    raise HTTPException(502,"inference_"+code) from None
                stage="output"
                if not out.is_file() or out.stat().st_size==0:
                    logging.warning("ZipVoice inference returned no output file")
                    raise HTTPException(502,"inference_output_missing")
                normalized=p/"output-pcm.wav"
                normalize_pcm(out,normalized,301)
                duration=pcm_duration(normalized, require_signal=True)
                if not 0.1<=duration<=300 or normalized.stat().st_size>20*1024*1024: raise HTTPException(502,"invalid output duration")
                return {"audio_b64":base64.b64encode(normalized.read_bytes()).decode(),"duration":duration,"model":"ebellob/ZipVoice-CA","license":"Apache-2.0","reference_quality":quality,"output_quality":reference_quality(normalized)}
            except MemoryPressure:
                logging.warning('ZipVoice stopped at memory safety threshold')
                raise HTTPException(503,'memory_pressure')
            except subprocess.TimeoutExpired:
                logging.warning('ZipVoice inference/audio conversion timed out')
                raise HTTPException(504,'inference timeout')
            except subprocess.CalledProcessError as exc:
                logging.warning("ZipVoice audio conversion failed (stage=%s, exit=%s)",stage,exc.returncode)
                raise HTTPException(422 if stage=="reference" else 502,stage+"_conversion_failed") from None
            except (OSError,wave.Error,ValueError) as exc:
                logging.warning("ZipVoice failed (stage=%s, error_type=%s)",stage,type(exc).__name__)
                raise HTTPException(422 if stage=="reference" else 502,stage+"_audio_invalid") from None
    finally:
        LOCK.release()
