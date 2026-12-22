"""Fine-tune ZipVoice-CA on one private corpus and upload the averaged weights.

Input: version, corpus_url (signed, expiring), corpus_sha256, upload_url (signed PUT), params.
Nothing is kept on the worker: the working directory is deleted at the end.
Stages follow egs/zipvoice/run_finetune.sh of the pinned ZipVoice-CA commit,
starting from the ZipVoice-CA checkpoint instead of the multilingual base.
"""
import hashlib, json, os, pathlib, shutil, subprocess, tarfile, tempfile, time, urllib.parse, re, math
import urllib.request
import wave
import runpod
import requests
from huggingface_hub import hf_hub_download

CODE = pathlib.Path("/opt/zipvoice")
MODULES = pathlib.Path("/opt/recipe-modules.txt").read_text().split()
TRAIN = next(m for m in MODULES if m.startswith("zipvoice.bin.train_zipvoice"))

def sha256(path):
    h = hashlib.sha256()
    with open(path, "rb") as f:
        for chunk in iter(lambda: f.read(1 << 20), b""): h.update(chunk)
    return h.hexdigest()

class _NoRedirect(urllib.request.HTTPRedirectHandler):
    def redirect_request(self, *args, **kwargs):
        return None  # a signed transfer URL never redirects; following one could reach internal hosts


# Only HTTPS, no redirects, no file:// or ftp:// handlers: job input cannot point the worker elsewhere.
_OPENER = urllib.request.OpenerDirector()
for _handler in (urllib.request.HTTPSHandler(), _NoRedirect(), urllib.request.HTTPErrorProcessor(), urllib.request.UnknownHandler()):
    _OPENER.add_handler(_handler)
_ALLOWED_HOSTS = {h.strip().lower() for h in os.environ.get("STUDIO_TRANSFER_HOSTS", "").split(",") if h.strip()}
MAX_CORPUS_BYTES = 3 * 1024**3


def transfer_url(url):
    """Signed Studio transfer endpoint only: https, the fine-tune I/O script, optional host allow-list."""
    u = urllib.parse.urlsplit(str(url))
    if u.scheme != "https" or not u.hostname or u.username or u.password or not u.path.endswith("/voice-finetune-io.php") or not u.query.startswith("t="):
        raise RuntimeError("transfer URL rejected")
    if _ALLOWED_HOSTS and u.hostname.lower() not in _ALLOWED_HOSTS:
        raise RuntimeError("transfer host not allowed")
    return urllib.parse.urlunsplit(u)


def download(url, dest):
    req = urllib.request.Request(transfer_url(url), method="GET")
    with _OPENER.open(req, timeout=600) as r, open(dest, "wb") as f:  # nosemgrep: python.lang.security.audit.dynamic-urllib-use-detected.dynamic-urllib-use-detected -- URL validated by transfer_url(): https only, Studio endpoint, no redirects, no file/ftp handlers.
        total = 0
        for chunk in iter(lambda: r.read(1 << 20), b""):
            total += len(chunk)
            if total > MAX_CORPUS_BYTES: raise RuntimeError("corpus too large")
            f.write(chunk)


def run(args, log):
    t = time.time()
    p = subprocess.run(args, cwd=CODE, stdout=subprocess.PIPE, stderr=subprocess.STDOUT, text=True)
    log.append({"cmd": args[2] if len(args) > 2 else args[0], "seconds": round(time.time() - t, 1)})
    if p.returncode != 0: raise RuntimeError(f"stage failed: {args[2] if len(args) > 2 else args}")
    return p.stdout

def exchange_target(url, version, op):
    # Deployment config, never a hostname supplied by the job. Refuse redirects.
    origin=urllib.parse.urlsplit(os.environ.get("STUDIO_FINETUNE_ORIGIN","https://studio.eveliax.com"))
    target=urllib.parse.urlsplit(url)
    if origin.scheme!="https" or not origin.hostname or origin.username or origin.password or origin.port not in (None,443) or origin.query or origin.fragment:
        raise ValueError("invalid configured origin")
    if target.scheme!="https" or target.netloc!=origin.netloc or target.path!=origin.path.rstrip("/")+"/voice-finetune-io.php" or target.fragment:
        raise ValueError("unapproved exchange URL")
    q=urllib.parse.parse_qs(target.query,strict_parsing=True)
    if set(q)!={"t"} or len(q["t"])!=1 or not re.fullmatch(str(version)+r"\."+op+r"\.\d+\.[a-f0-9]{64}",q["t"][0]):
        raise ValueError("invalid exchange capability")
    return origin.hostname,target.path+"?"+target.query

def training_parameters(data):
    fields={"base_lr":(1e-6,1e-3),"num_iters":(1,20000),"save_every_n":(1,20000),"max_duration":(10,400),"avg":(1,20)}
    result={}
    for name,(lo,hi) in fields.items():
        value=data[name]
        if type(value) not in (int,float) or not math.isfinite(value) or not lo<=value<=hi or (name!="base_lr" and int(value)!=value):
            raise ValueError("invalid training parameter")
        result[name]=float(value) if name=="base_lr" else int(value)
    if result["save_every_n"]>result["num_iters"] or result["num_iters"] % result["save_every_n"] or result["avg"]>result["num_iters"]//result["save_every_n"]:
        raise ValueError("invalid training schedule")
    return result

def download_corpus(url,version,path):
    host,target=exchange_target(url,version,"get")
    with requests.Session() as session:
        session.trust_env=False
        with session.get("https://"+host+target,timeout=(10,120),allow_redirects=False,stream=True) as response:
            if response.status_code!=200:raise RuntimeError("corpus not available")
            total=0
            with path.open("xb") as out:
                for block in response.iter_content(1024*1024):
                    total+=len(block)
                    if total>3*1024**3:raise RuntimeError("corpus too large")
                    out.write(block)

def upload_weights(url,version,weights,digest):
    host,target=exchange_target(url,version,"put")
    size=weights.stat().st_size
    if not 50*1024**2<=size<=3*1024**3:raise ValueError("invalid weights size")
    with requests.Session() as session:
        session.trust_env=False
        with weights.open("rb") as stream:
            with session.put("https://"+host+target,data=stream,headers={"X-Content-SHA256":digest,"Content-Length":str(size),"Content-Type":"application/octet-stream"},timeout=(10,1800),allow_redirects=False,stream=True) as response:
                if response.status_code!=200:raise RuntimeError("weights rejected")
                raw=response.raw.read(65537,decode_content=True)
                if len(raw)>65536:raise RuntimeError("upload response too large")
                return json.loads(raw)

def handler(job):
    inp = job["input"]; log = []
    try:
        version=inp["version"]
        if type(version) is not int or version<1:raise ValueError("invalid version")
        params=training_parameters(inp["params"])
        exchange_target(inp["corpus_url"],version,"get");exchange_target(inp["upload_url"],version,"put")
    except (ValueError,TypeError,KeyError):return {"ok":False,"error":"invalid training request"}
    work = pathlib.Path(tempfile.mkdtemp(prefix="zipvoice-ft-"))
    (work / "data").mkdir()
    try:
        pkg = work / "corpus.tar.gz"
        download_corpus(inp["corpus_url"],version,pkg)
        if sha256(pkg) != inp["corpus_sha256"]: raise RuntimeError("corpus hash mismatch")
        with tarfile.open(pkg) as t:
            members = t.getmembers()
            if len(members) > 20000 or sum(m.size for m in members) > 3 * 1024**3:
                raise RuntimeError("corpus exceeds extraction limits")
            for m in members:
                if pathlib.PurePosixPath(m.name).is_absolute() or ".." in pathlib.PurePosixPath(m.name).parts or not (m.isfile() or m.isdir()):
                    raise RuntimeError("unsafe corpus entry")
            t.extractall(work / "data", members=members, filter="data")
        pkg.unlink()
        data = work / "data"
        # Reject malformed or leaking splits before feature extraction or GPU training.
        seen_ids, seen_audio = set(), set()
        corpus_stats = {}
        for subset in ("train", "dev"):
            rows = [l.split("\t") for l in (data / f"custom_{subset}.tsv").read_text(encoding="utf-8").splitlines() if l.strip()]
            normalized = []
            seconds = 0.0
            for i, t, p in rows:
                audio = (data / p).resolve()
                if not audio.is_relative_to(data.resolve()) or not audio.is_file():
                    raise RuntimeError("invalid corpus audio path")
                if not i.strip() or not t.strip() or i in seen_ids:
                    raise RuntimeError("invalid or duplicate corpus ID")
                digest = sha256(audio)
                if digest in seen_audio:
                    raise RuntimeError("duplicate corpus audio")
                with wave.open(str(audio), "rb") as wav:
                    rate = wav.getframerate()
                    duration = wav.getnframes() / rate
                    if wav.getnchannels() != 1 or wav.getsampwidth() != 2 or not 8000 <= rate <= 48000 or not 0.5 <= duration <= 25:
                        raise RuntimeError("invalid training WAV")
                seen_ids.add(i)
                seen_audio.add(digest)
                seconds += duration
                normalized.append(f"{i}\t{t}\t{audio}\n")
            if not normalized or (subset == "train" and seconds < 600):
                raise RuntimeError("insufficient corpus duration")
            corpus_stats[subset] = {"clips": len(normalized), "seconds": round(seconds, 2)}
            (data / f"custom_{subset}.tsv").write_text("".join(normalized), encoding="utf-8")
        man, fb = work / "manifests", work / "fbank"
        for subset in ("train", "dev"):
            run(["python3", "-m", "zipvoice.bin.prepare_dataset", "--tsv-path", str(data / f"custom_{subset}.tsv"), "--prefix", "custom-finetune", "--subset", f"raw_{subset}", "--num-jobs", "4", "--output-dir", str(man)], log)
            run(["python3", "-m", "zipvoice.bin.prepare_tokens", "--input-file", str(man / f"custom-finetune_cuts_raw_{subset}.jsonl.gz"), "--output-file", str(man / f"custom-finetune_cuts_{subset}.jsonl.gz"), "--tokenizer", "espeak", "--lang", "ca"], log)
            run(["python3", "-m", "zipvoice.bin.compute_fbank", "--source-dir", str(man), "--dest-dir", str(fb), "--dataset", "custom-finetune", "--subset", subset, "--num-jobs", "4"], log)
        models = work / "models"; models.mkdir()
        ckpt = hf_hub_download("ebellob/ZipVoice-CA", "zipvoice_ca.pt", revision="e895347631e9fea67e6ca40c5f8ce61484d5b0d1", local_dir=models)
        tokens = hf_hub_download("k2-fsa/ZipVoice", "zipvoice/tokens.txt", revision="c2bef530e0708c19833c94b239d935e341c85ece", local_dir=models)
        model_json = hf_hub_download("k2-fsa/ZipVoice", "zipvoice/model.json", revision="c2bef530e0708c19833c94b239d935e341c85ece", local_dir=models)
        exp = work / "exp"
        out = run(["python3", "-m", TRAIN, "--world-size", "1", "--use-fp16", "1", "--finetune", "1", "--base-lr", str(params["base_lr"]), "--num-iters", str(params["num_iters"]),
                   "--save-every-n", str(params["save_every_n"]), "--max-duration", str(params["max_duration"]), "--max-len", "25", "--model-config", model_json, "--checkpoint", ckpt, "--tokenizer", "espeak", "--lang", "ca",
                   "--token-file", tokens, "--dataset", "custom", "--train-manifest", str(fb / "custom-finetune_cuts_train.jsonl.gz"), "--dev-manifest", str(fb / "custom-finetune_cuts_dev.jsonl.gz"), "--exp-dir", str(exp)], log)
        losses = [l for l in out.splitlines() if "loss" in l.lower()][-5:]
        run(["python3", "-m", "zipvoice.bin.generate_averaged_model", "--iter", str(params["num_iters"]), "--avg", str(params["avg"]), "--model-name", "zipvoice", "--exp-dir", str(exp)], log)
        weights = exp / f"iter-{params['num_iters']}-avg-{params['avg']}.pt"
        if not weights.is_file(): raise RuntimeError("averaged checkpoint missing")
        digest = sha256(weights)
        uploaded=upload_weights(inp["upload_url"],version,weights,digest)
        return {"ok": True, "sha256": digest, "bytes": weights.stat().st_size, "uploaded": uploaded, "losses": losses, "corpus": corpus_stats, "stages": log, "train_module": TRAIN,
                "model_json_sha256": sha256(model_json), "tokens_sha256": sha256(tokens)}
    except Exception as e:
        return {"ok": False, "error": "fine-tuning failed: " + type(e).__name__, "stages": log}
    finally:
        shutil.rmtree(work, ignore_errors=True)

runpod.serverless.start({"handler": handler})
