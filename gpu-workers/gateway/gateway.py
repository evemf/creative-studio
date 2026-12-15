"""Eveliax GPU gateway: serves any of our RunPod-style handlers over authenticated HTTP,
so the same versioned image runs on Modal, Beam or an independent GPU server.

Contract eveliax-gpu/1 (mirrors the RunPod serverless API used by src/Gpu.php):
  POST /run          {"input": {...}, "policy": {"executionTimeout": ms}} -> {"id", "status"}
  GET  /status/<id>  -> {"id", "status", "output"?, "error"?, "executionTime"?, "delayTime"?}
  POST /cancel/<id>  -> {"id", "status"}
  GET  /health       -> {"contract", "gpu", "busy", "queued", "handler"}
Status values: IN_QUEUE, IN_PROGRESS, COMPLETED, FAILED, CANCELLED, TIMED_OUT.

Every request needs "Authorization: Bearer $GATEWAY_TOKEN" (>= 32 characters).
Jobs run one at a time in a persistent child process that imports the handler once
(models stay loaded). A timeout or cancellation kills that process, so GPU work and
billing stop at the quoted limit; the next job starts a fresh process.

Run inside a worker image (working directory holds handler.py):
  GATEWAY_TOKEN=... python -u /opt/eveliax/gateway.py
Environment: GATEWAY_TOKEN, GATEWAY_PORT (8000), GATEWAY_HANDLER (handler),
GATEWAY_MAX_QUEUE (4), GATEWAY_MAX_TIMEOUT (3600 s), GATEWAY_RESULT_TTL (3600 s),
GATEWAY_MAX_BODY (33554432 bytes).
"""
import hmac
import importlib
import json
import multiprocessing as mp
import os
import re
import subprocess
import sys
import threading
import time
import uuid
from collections import OrderedDict
from http.server import BaseHTTPRequestHandler, ThreadingHTTPServer

CONTRACT = "eveliax-gpu/1"
JOB_ID = re.compile(r"^[A-Za-z0-9_-]{6,120}$")
TERMINAL = {"COMPLETED", "FAILED", "CANCELLED", "TIMED_OUT"}


def env_int(name, default, low, high):
    try:
        value = int(os.environ.get(name, default))
    except ValueError:
        value = default
    return max(low, min(high, value))


def child_main(module_name, conn):
    """Persistent executor: import once, then run jobs received over the pipe."""
    sys.path.insert(0, os.getcwd())
    try:
        handler = getattr(importlib.import_module(module_name), "handler")
    except Exception as exc:  # report the import failure for every job
        handler = None
        import_error = f"{type(exc).__name__}: {exc}"[:500]
    while True:
        try:
            job = conn.recv()
        except EOFError:
            return
        if handler is None:
            conn.send({"ok": False, "error": "handler import failed: " + import_error})
            continue
        try:
            output = handler({"id": job["id"], "input": job["input"]})
            if hasattr(output, "__next__"):
                output = list(output)
            json.dumps(output)
            conn.send({"ok": True, "output": output})
        except Exception as exc:
            conn.send({"ok": False, "error": f"{type(exc).__name__}: {exc}"[:500]})


class Executor:
    def __init__(self, module_name, max_queue, max_timeout, result_ttl):
        self.module_name = module_name
        self.max_queue = max_queue
        self.max_timeout = max_timeout
        self.result_ttl = result_ttl
        self.jobs = OrderedDict()
        self.queue = []
        self.lock = threading.Condition()
        self.proc = None
        self.conn = None
        self.current = None
        threading.Thread(target=self.loop, daemon=True).start()

    def spawn(self):
        ctx = mp.get_context("spawn")
        parent, child = ctx.Pipe()
        self.proc = ctx.Process(target=child_main, args=(self.module_name, child), daemon=True)
        self.proc.start()
        self.conn = parent

    def kill(self):
        if self.proc is not None:
            self.proc.kill()
            self.proc.join(5)
        self.proc = None
        self.conn = None

    def submit(self, payload, timeout_s):
        with self.lock:
            self.expire()
            if len(self.queue) >= self.max_queue:
                return None
            job_id = uuid.uuid4().hex
            self.jobs[job_id] = {"id": job_id, "status": "IN_QUEUE", "input": payload, "timeout": timeout_s,
                                 "created": time.time(), "started": None, "finished": None}
            self.queue.append(job_id)
            self.lock.notify_all()
            return job_id

    def cancel(self, job_id):
        with self.lock:
            job = self.jobs.get(job_id)
            if job is None:
                return None
            if job["status"] == "IN_QUEUE":
                self.queue.remove(job_id)
                self.finish(job, "CANCELLED", error="cancelled before start")
            elif job["status"] == "IN_PROGRESS":
                job["cancel"] = True
                self.lock.notify_all()
            return job["status"]

    def finish(self, job, status, output=None, error=None):
        job.update(status=status, finished=time.time())
        job.pop("input", None)
        if output is not None:
            job["output"] = output
        if error is not None:
            job["error"] = error

    def expire(self):
        cutoff = time.time() - self.result_ttl
        for job_id in [k for k, j in self.jobs.items() if j["finished"] and j["finished"] < cutoff]:
            del self.jobs[job_id]

    def view(self, job_id):
        with self.lock:
            job = self.jobs.get(job_id)
            if job is None:
                return None
            out = {"id": job_id, "status": job["status"]}
            for key in ("output", "error"):
                if key in job:
                    out[key] = job[key]
            if job["started"]:
                out["delayTime"] = int((job["started"] - job["created"]) * 1000)
                out["executionTime"] = int(((job["finished"] or time.time()) - job["started"]) * 1000)
            return out

    def loop(self):
        while True:
            with self.lock:
                while not self.queue:
                    self.lock.wait()
                job = self.jobs[self.queue.pop(0)]
                job.update(status="IN_PROGRESS", started=time.time())
                self.current = job["id"]
                payload, timeout_s = job["input"], job["timeout"]
            if self.proc is None or not self.proc.is_alive():
                self.spawn()
            self.conn.send({"id": job["id"], "input": payload})
            deadline = job["started"] + timeout_s
            result, status, error = None, None, None
            while True:
                if self.conn.poll(0.5):
                    try:
                        result = self.conn.recv()
                    except EOFError:
                        status, error = "FAILED", "worker process exited"
                    break
                if job.get("cancel"):
                    status, error = "CANCELLED", "cancelled while running"
                    break
                if time.time() >= deadline:
                    status, error = "TIMED_OUT", f"execution exceeded {timeout_s} s"
                    break
                if not self.proc.is_alive():
                    status, error = "FAILED", "worker process exited"
                    break
            if status is not None:
                self.kill()
            with self.lock:
                if status is not None:
                    self.finish(job, status, error=error)
                elif result.get("ok"):
                    self.finish(job, "COMPLETED", output=result["output"])
                else:
                    self.finish(job, "FAILED", error=result.get("error", "handler error"))
                self.current = None


def gpu_name():
    if os.environ.get("GATEWAY_GPU"):
        return os.environ["GATEWAY_GPU"][:120]
    try:
        out = subprocess.run(["nvidia-smi", "--query-gpu=name", "--format=csv,noheader"], capture_output=True, text=True, timeout=5)
        return out.stdout.strip().splitlines()[0][:120] if out.returncode == 0 and out.stdout.strip() else None
    except Exception:
        return None


def make_handler(executor, token, max_body, handler_name):
    gpu = gpu_name()

    class Handler(BaseHTTPRequestHandler):
        server_version = "EveliaxGateway/1"
        sys_version = ""

        def log_message(self, fmt, *args):  # never log bodies or headers
            sys.stderr.write("%s %s\n" % (self.command, self.path.split("?")[0][:80]))

        def reply(self, code, body):
            data = json.dumps(body).encode()
            self.send_response(code)
            self.send_header("Content-Type", "application/json")
            self.send_header("Content-Length", str(len(data)))
            self.send_header("Cache-Control", "no-store")
            self.end_headers()
            self.wfile.write(data)

        def authorized(self):
            supplied = self.headers.get("Authorization", "")
            if hmac.compare_digest(supplied.encode(), ("Bearer " + token).encode()):
                return True
            self.reply(401, {"error": "unauthorized"})
            return False

        def do_GET(self):
            if not self.authorized():
                return
            if self.path == "/health":
                with executor.lock:
                    busy, queued = executor.current is not None, len(executor.queue)
                return self.reply(200, {"contract": CONTRACT, "gpu": gpu, "busy": busy, "queued": queued, "handler": handler_name})
            match = re.fullmatch(r"/status/([^/]+)", self.path)
            if match and JOB_ID.match(match.group(1)):
                view = executor.view(match.group(1))
                return self.reply(200, view) if view else self.reply(404, {"error": "not found"})
            self.reply(404, {"error": "not found"})

        def do_POST(self):
            if not self.authorized():
                return
            length = int(self.headers.get("Content-Length") or 0)
            if length < 0 or length > max_body:
                return self.reply(413, {"error": "body too large"})
            raw = self.rfile.read(length) if length else b"{}"
            if self.path == "/run":
                try:
                    body = json.loads(raw)
                    payload = body["input"]
                    if not isinstance(payload, dict):
                        raise ValueError
                    timeout_ms = int(body.get("policy", {}).get("executionTimeout", 0))
                except Exception:
                    return self.reply(400, {"error": "expected {input: {...}, policy: {executionTimeout}}"})
                if timeout_ms < 1000 or timeout_ms > executor.max_timeout * 1000:
                    return self.reply(400, {"error": f"executionTimeout must be between 1 and {executor.max_timeout} s"})
                job_id = executor.submit(payload, timeout_ms / 1000)
                if job_id is None:
                    return self.reply(429, {"error": "queue full"})
                return self.reply(200, {"id": job_id, "status": "IN_QUEUE"})
            match = re.fullmatch(r"/cancel/([^/]+)", self.path)
            if match and JOB_ID.match(match.group(1)):
                status = executor.cancel(match.group(1))
                return self.reply(200, {"id": match.group(1), "status": status}) if status else self.reply(404, {"error": "not found"})
            self.reply(404, {"error": "not found"})

    return Handler


def main():
    token = os.environ.get("GATEWAY_TOKEN", "")
    if len(token) < 32:
        sys.exit("GATEWAY_TOKEN must have at least 32 characters")
    handler_name = os.environ.get("GATEWAY_HANDLER", "handler")
    if not re.fullmatch(r"[A-Za-z_][A-Za-z0-9_]*", handler_name):
        sys.exit("invalid GATEWAY_HANDLER")
    executor = Executor(handler_name, env_int("GATEWAY_MAX_QUEUE", 4, 1, 64), env_int("GATEWAY_MAX_TIMEOUT", 3600, 10, 86400),
                        env_int("GATEWAY_RESULT_TTL", 3600, 60, 86400))
    server = ThreadingHTTPServer(("0.0.0.0", env_int("GATEWAY_PORT", 8000, 1, 65535)),
                                 make_handler(executor, token, env_int("GATEWAY_MAX_BODY", 33554432, 1024, 268435456), handler_name))
    server.serve_forever()


if __name__ == "__main__":
    main()
