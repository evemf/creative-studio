"""Fine-tune ZipVoice-CA on one private corpus and upload the averaged weights.

Input: version, corpus_url (signed, expiring), corpus_sha256, upload_url (signed PUT), params.
Nothing is kept on the worker: the working directory is deleted at the end.
Stages follow egs/zipvoice/run_finetune.sh of the pinned ZipVoice-CA commit,
starting from the ZipVoice-CA checkpoint instead of the multilingual base.
"""
import hashlib, json, os, pathlib, shutil, subprocess, tarfile, tempfile, time, urllib.parse, urllib.request
import runpod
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

def handler(job):
    inp = job["input"]; params = inp["params"]; log = []
    work = pathlib.Path(tempfile.mkdtemp(prefix="zipvoice-ft-"))
    (work / "data").mkdir()
    try:
        pkg = work / "corpus.tar.gz"
        download(inp["corpus_url"], pkg)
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
        for subset in ("train", "dev"):   # recipe TSV: {uniq_id}\t{text}\t{wav_path}; make paths absolute
            rows = [l.split("\t") for l in (data / f"custom_{subset}.tsv").read_text().splitlines() if l.strip()]
            normalized = []
            for i, t, p in rows:
                audio = (data / p).resolve()
                if not audio.is_relative_to(data.resolve()) or not audio.is_file():
                    raise RuntimeError("invalid corpus audio path")
                normalized.append(f"{i}\t{t}\t{audio}\n")
            (data / f"custom_{subset}.tsv").write_text("".join(normalized))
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
        with open(weights, "rb") as body:
            req = urllib.request.Request(transfer_url(inp["upload_url"]), data=body, method="PUT", headers={"X-Content-SHA256": digest, "Content-Length": str(weights.stat().st_size), "Content-Type": "application/octet-stream"})
            with _OPENER.open(req, timeout=1800) as r: uploaded = json.loads(r.read(1 << 20))  # nosemgrep: python.lang.security.audit.dynamic-urllib-use-detected.dynamic-urllib-use-detected -- validated Studio transfer URL, HTTPS-only opener without redirects.
        return {"ok": True, "sha256": digest, "bytes": weights.stat().st_size, "uploaded": uploaded, "losses": losses, "stages": log, "train_module": TRAIN,
                "model_json_sha256": sha256(model_json), "tokens_sha256": sha256(tokens)}
    except Exception as e:
        return {"ok": False, "error": "fine-tuning failed: " + type(e).__name__, "stages": log}
    finally:
        shutil.rmtree(work, ignore_errors=True)

runpod.serverless.start({"handler": handler})
