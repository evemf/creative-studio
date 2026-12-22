#!/usr/bin/env python3
"""Track approved Studio CPU service source trees, without changing secrets or billing."""
import argparse
from datetime import datetime, timezone
import fcntl
import json
import os
from pathlib import Path
import re
import shutil
import subprocess
import tempfile
import time

ROOT = Path("/var/lib/eveliax-service-updater")
REMOTE = "https://github.com/evemf/creative-studio.git"
LABEL = "com.eveliax.source-tree"
SERVICES = {
    "speech": ("deployment/speech", [
        ["-m", "unittest", "test_voice_quality", "test_voice_profiles", "test_matxa_text",
         "test_catalan_pronunciation", "test_speech_slots"], ["test_contract.py"]]),
    "zipvoice": ("deployment/zipvoice", [
        ["-m", "unittest", "test_audio_io", "test_runtime_limits", "test_clone_contract"]]),
    "scene-motion": ("deployment/scene-motion", [
        ["-m", "unittest", "discover", "-s", "/app", "-p", "test_scene.py"]]),
    "image": ("gpu-workers/image", [
        ["-c", "import server; assert server.health()['status']=='ok'; "
         "from PIL import Image; assert server.retouch(Image.new('RGB',(64,64))).size==(64,64)"]]),
}

def run(args, capture=False, timeout=1800, cwd=None):
    return subprocess.run(args, cwd=cwd, check=True, timeout=timeout, text=True,
                          stdout=subprocess.PIPE if capture else None,
                          stderr=subprocess.PIPE if capture else None).stdout

def docker(*args):
    return run(["docker", *args], capture=True, timeout=30)

def inspect(name):
    try:
        return json.loads(docker("inspect", name))[0]
    except subprocess.CalledProcessError:
        return None

def atomic(path, data):
    tmp = path.with_suffix(".tmp")
    tmp.write_text(json.dumps(data, indent=2) + "\n")
    os.chmod(tmp, 0o600)
    tmp.replace(path)

def source():
    git = ROOT / "source.git"
    if not git.exists():
        run(["git", "init", "--bare", str(git)], capture=True)
    prefix = ["git", "--git-dir", str(git)]
    run(prefix + ["fetch", "--no-tags", "--depth=1", REMOTE,
                  "+refs/heads/production:refs/heads/production",
                  "+refs/heads/main:refs/heads/main"], capture=True, timeout=180)
    sha = run(prefix + ["rev-parse", "refs/heads/production"], True).strip()
    if not re.fullmatch(r"[a-f0-9]{40}", sha):
        raise RuntimeError("Invalid production commit")
    main_sha = run(prefix + ["rev-parse", "refs/heads/main"], True).strip()
    return prefix, sha, main_sha

def resource_room():
    mem = Path("/proc/meminfo").read_text()
    avail = int(re.search(r"^MemAvailable:\s+(\d+)", mem, re.M).group(1))
    return avail >= 8 * 1024 * 1024 and shutil.disk_usage(ROOT).free >= 25 * 1024**3

def health(name, attempts=1):
    token = {"zipvoice": "ZIPVOICE_TOKEN", "scene-motion": "SCENE_MOTION_TOKEN"}.get(name, "")
    port = 7860 if name in ("scene-motion", "image") else 8000
    check = (
        "import json,os,sys,urllib.request;"
        "r=urllib.request.Request('http://127.0.0.1:'+sys.argv[1]+'/health');"
        "r.add_header('Authorization','Bearer '+os.environ[sys.argv[2]]) if sys.argv[2] else None;"
        "d=json.load(urllib.request.urlopen(r,timeout=8));"
        "assert d.get('ok') or d.get('status')=='ok' or d.get('checkpoint_present')"
    )
    for _ in range(attempts):
        try:
            docker("exec", "eveliax-" + name, "python", "-c", check, str(port), token)
            return True
        except (subprocess.CalledProcessError, subprocess.TimeoutExpired):
            if attempts > 1:
                time.sleep(3)
    return False

def environment(info):
    return dict(item.split("=", 1) for item in info["Config"].get("Env", []) if "=" in item)

def compose_base(info, name, managed):
    labels = info["Config"].get("Labels") or {}
    project = labels.get("com.docker.compose.project", "")
    service = labels.get("com.docker.compose.service", "")
    directory = Path(labels.get("com.docker.compose.project.working_dir", ""))
    paths = [Path(p) for p in labels.get("com.docker.compose.project.config_files", "").split(",") if p]
    paths = [p for p in paths if p != managed]
    if not re.fullmatch(r"[a-z0-9][a-z0-9_-]*", project) or service != name:
        raise RuntimeError("Unknown Compose project/service; no changes made")
    if not directory.is_absolute() or not directory.is_dir() or not paths:
        raise RuntimeError("Missing Compose directory/configuration")
    if any(not p.is_absolute() or not p.is_file() for p in paths):
        raise RuntimeError("Original Compose files unavailable")
    args = ["docker", "compose", "--project-directory", str(directory), "-p", project]
    for p in paths:
        args += ["-f", str(p)]
    cfg = json.loads(run(args + ["config", "--format", "json"], True, cwd=directory))
    if cfg.get("services", {}).get(service, {}).get("container_name") != "eveliax-" + name:
        raise RuntimeError("Compose container identity differs")
    if any(m.get("Destination", "").rstrip("/") in ("", "/app") or m.get("Destination", "").startswith("/app/") for m in info.get("Mounts", [])):
        raise RuntimeError("Local application bind mount; automatic replacement refused")
    return args, directory

def upgrade(name, context, tests, prefix, sha, tree, info):
    if not resource_room():
        raise RuntimeError("Insufficient free RAM (8 GiB) or disk (25 GiB); deferred")
    overrides = ROOT / "overrides"
    overrides.mkdir(exist_ok=True, mode=0o700)
    managed = overrides / (name + ".json")
    args, cwd = compose_base(info, name, managed)
    old_image = info["Image"]
    rollback = "eveliax-managed/" + name + ":rollback-" + old_image.split(":")[-1][:16]
    candidate = "eveliax-managed/" + name + ":" + tree
    docker("image", "tag", old_image, rollback)
    settings = {"image": candidate}
    old_settings = {"image": rollback}
    if name == "speech":
        settings["environment"] = {"CATALAN_ENGINE": "matxa", "MATXA_VOICES": "ca-ona,ca-pau"}
        old_env = environment(info)
        old_settings["environment"] = {k: old_env.get(k, "") for k in settings["environment"]}
    spec = {"services": {name: settings}}
    with tempfile.TemporaryDirectory(dir=ROOT) as tmp:
        stage = Path(tmp)
        # Extract only the fixed, trusted production build context, never .env files from the host.
        archive = stage / "source.tar"
        run(prefix + ["archive", "--format=tar", "--output=" + str(archive), sha, context])
        run(["tar", "-xf", str(archive), "-C", str(stage)])
        run(["docker", "build", "--label", LABEL + "=" + tree,
             "--label", "org.opencontainers.image.revision=" + sha,
             "-t", candidate, str(stage / context)])
        test_override = stage / "candidate.json"
        atomic(test_override, spec)
        test_args = args + ["-f", str(test_override)]
        for test in tests:
            run(test_args + ["run", "--rm", "--no-deps", "--no-build", "--pull", "never", "-T",
                             "--entrypoint", "python", name, *test], timeout=1200, cwd=cwd)
    # Only the existing service is replaced. No volume removal, no external GPU calls.
    atomic(managed, spec)
    active_args = args + ["-f", str(managed)]
    try:
        run(active_args + ["up", "-d", "--no-deps", "--no-build", "--pull", "never",
                           "--force-recreate", name], cwd=cwd, timeout=180)
        new = inspect("eveliax-" + name)
        if not new or (new["Config"].get("Labels") or {}).get(LABEL) != tree:
            raise RuntimeError("Expected candidate image is not running")
        if not health(name, 40):
            raise RuntimeError("Candidate health failed")
        if name == "speech":
            if environment(new).get("MATXA_VOICES") != "ca-ona,ca-pau" or environment(new).get("CATALAN_ENGINE") != "matxa":
                raise RuntimeError("Catalan voice configuration not applied")
    except Exception:
        atomic(managed, {"services": {name: old_settings}})
        run(active_args + ["up", "-d", "--no-deps", "--no-build", "--pull", "never",
                           "--force-recreate", name], cwd=cwd, timeout=180)
        restored = inspect("eveliax-" + name)
        if not restored or restored["Image"] != old_image or not health(name, 40):
            raise RuntimeError("Rollback health failed; inspect service")
        raise RuntimeError("Candidate rejected; previous image restored")
    return candidate

def main():
    parser = argparse.ArgumentParser()
    parser.add_argument("--apply", action="store_true", help="Update existing managed services")
    parser.add_argument("--only", choices=list(SERVICES))
    parser.add_argument("--retry", action="store_true", help="Retry a previously rejected source tree")
    opts = parser.parse_args()
    if os.geteuid() != 0:
        raise SystemExit("Run as root")
    os.umask(0o077)
    ROOT.mkdir(mode=0o700, exist_ok=True)
    with (ROOT / "lock").open("a") as lock:
        try:
            fcntl.flock(lock, fcntl.LOCK_EX | fcntl.LOCK_NB)
        except BlockingIOError:
            raise SystemExit("Updater already running")
        prefix, sha, main_sha = source()
        state_file = ROOT / "rejected.json"
        rejected = json.loads(state_file.read_text()) if state_file.exists() else {}
        report = {"checked_at": datetime.now(timezone.utc).isoformat(), "production_commit": sha, "preproduction_commit": main_sha, "services": {}, "external": {}}
        failed = False
        for name, (context, tests) in SERVICES.items():
            if opts.only and name != opts.only:
                continue
            tree = run(prefix + ["rev-parse", sha + ":" + context], True).strip()
            info = inspect("eveliax-" + name)
            row = {"expected_tree": tree}
            report["services"][name] = row
            if not info or not info["State"]["Running"]:
                row["state"] = "not_running"; failed = True; continue
            labels = info["Config"].get("Labels") or {}
            installed = labels.get(LABEL)
            row.update(installed_tree=installed, healthy=health(name))
            drift = name == "speech" and (environment(info).get("CATALAN_ENGINE") != "matxa"
                     or environment(info).get("MATXA_VOICES") != "ca-ona,ca-pau")
            if installed == tree and not drift:
                row["state"] = "current" if row["healthy"] else "unhealthy"
                failed |= not row["healthy"]
                continue
            row["state"] = "untracked" if not installed else "update_available"
            if drift:
                row["configuration"] = "Both Catalan voices must use Matxa"
            if not opts.apply:
                continue
            if rejected.get(name) == tree and not opts.retry:
                row["state"] = "previously_rejected"; failed = True; continue
            if not resource_room():
                row["state"] = "deferred_resources"; failed = True; continue
            try:
                row["image"] = upgrade(name, context, tests, prefix, sha, tree, info)
                row.update(state="updated", installed_tree=tree, healthy=True)
                rejected.pop(name, None)
            except Exception as exc:
                # Do not log full command lines or provider secrets.
                row["state"] = "update_failed"
                row["error"] = str(exc) if isinstance(exc, RuntimeError) else type(exc).__name__
                rejected[name] = tree
                failed = True
            atomic(state_file, rejected)
            atomic(ROOT / "status.json", report)
        for name in ("eveliax-ollama", "eveliax-searxng"):
            info = inspect(name)
            report["external"][name] = {"running": bool(info and info["State"]["Running"]),
                "image": info["Config"]["Image"] if info else None,
                "image_id": info["Image"] if info else None,
                "policy": "review pinned upstream versions; never update mutable latest tags automatically"}
        report["external"]["RunPod"] = {"policy": "external endpoints; published image digests require separate approval"}
        try:
            ollama = docker("exec", "eveliax-ollama", "ollama", "list")
            report["external"]["eveliax-ollama"]["catalogue_available"] = True
            report["external"]["eveliax-ollama"]["models"] = [line.split()[0] for line in ollama.splitlines()[1:] if line.strip()]
        except (subprocess.CalledProcessError, subprocess.TimeoutExpired):
            report["external"]["eveliax-ollama"]["catalogue_available"] = False
        report["applications"] = {}
        for container in docker("ps", "--filter", "name=web-", "--format", "{{.Names}}").splitlines():
            try:
                result = json.loads(docker("exec", container, "php", "/app/bin/health.php", "--deployment"))
                host = result.get("host") or container
                report["applications"][host] = {k: result.get(k) for k in ("source_commit", "worker", "database", "generation_free_only")}
                expected = main_sha if host == "studio-dev.eveliax.com" else sha if host == "studio.eveliax.com" else None
                report["applications"][host]["expected_commit"] = expected
                report["applications"][host]["matches_expected_head"] = result.get("source_commit") == expected if expected else None
            except (subprocess.CalledProcessError, subprocess.TimeoutExpired, ValueError):
                report["applications"][container] = {"state": "diagnostic_unavailable"}
        atomic(ROOT / "status.json", report)
        print(json.dumps(report, indent=2))
        return int(failed)

if __name__ == "__main__":
    raise SystemExit(main())
