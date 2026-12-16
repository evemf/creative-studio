"""Protocol test for gateway.py with a tiny CPU handler (no models, no GPU).
Run: python3 gpu-workers/gateway/test_gateway.py"""
import json
import os
import socket
import subprocess
import sys
import tempfile
import time
import urllib.error
import urllib.request

HERE = os.path.dirname(os.path.abspath(__file__))
TOKEN = "t" * 40
HANDLER = '''
import os, time
LOADS = os.getpid()
def handler(job):
    inp = job["input"]
    if inp.get("sleep"):
        time.sleep(inp["sleep"])
    if inp.get("fail"):
        raise RuntimeError("boom")
    return {"echo": inp.get("text"), "pid": LOADS}
'''


def free_port():
    with socket.socket() as s:
        s.bind(("127.0.0.1", 0))
        return s.getsockname()[1]


def call(port, method, path, body=None, token=TOKEN):
    req = urllib.request.Request(f"http://127.0.0.1:{port}{path}", method=method,
                                 data=None if body is None else json.dumps(body).encode(),
                                 headers={"Authorization": "Bearer " + token, "Content-Type": "application/json"})
    try:
        # nosemgrep: python.lang.security.audit.dynamic-urllib-use-detected.dynamic-urllib-use-detected -- manual acceptance script run by an operator against a worker URL they pass in; not deployed code.
        with urllib.request.urlopen(req, timeout=10) as r:
            return r.status, json.loads(r.read())
    except urllib.error.HTTPError as e:
        return e.code, json.loads(e.read() or b"{}")


def wait(port, job, states, limit=20):
    end = time.time() + limit
    while time.time() < end:
        code, body = call(port, "GET", f"/status/{job}")
        if body.get("status") in states:
            return body
        time.sleep(0.2)
    raise AssertionError(f"job {job} never reached {states}: {body}")


checks = 0


def check(cond, label):
    global checks
    if not cond:
        raise AssertionError(label)
    checks += 1


def main():
    work = tempfile.mkdtemp(prefix="gateway-test-")
    with open(os.path.join(work, "handler.py"), "w") as f:
        f.write(HANDLER)
    port = free_port()
    env = dict(os.environ, GATEWAY_TOKEN=TOKEN, GATEWAY_PORT=str(port), GATEWAY_MAX_QUEUE="2", GATEWAY_GPU="test-cpu")
    proc = subprocess.Popen([sys.executable, "-u", os.path.join(HERE, "gateway.py")], cwd=work, env=env, stderr=subprocess.DEVNULL)
    try:
        for _ in range(50):
            try:
                if call(port, "GET", "/health")[0] == 200:
                    break
            except OSError:
                time.sleep(0.1)
        code, health = call(port, "GET", "/health")
        check(code == 200 and health["contract"] == "eveliax-gpu/1" and health["gpu"] == "test-cpu", "health reports contract and GPU")
        check(call(port, "GET", "/health", token="wrong" * 8)[0] == 401, "wrong token refused")
        check(call(port, "POST", "/run", {"input": {"text": "x"}, "policy": {"executionTimeout": 5000}}, token="")[0] == 401, "missing token refused")
        check(call(port, "POST", "/run", {"input": {"text": "x"}})[0] == 400, "execution timeout is mandatory")
        check(call(port, "POST", "/run", {"input": "x", "policy": {"executionTimeout": 5000}})[0] == 400, "input must be an object")

        code, run = call(port, "POST", "/run", {"input": {"text": "hola"}, "policy": {"executionTimeout": 20000}})
        check(code == 200 and run["status"] == "IN_QUEUE", "job accepted")
        done = wait(port, run["id"], {"COMPLETED", "FAILED"})
        check(done["status"] == "COMPLETED" and done["output"]["echo"] == "hola" and "executionTime" in done, "job completed with output and timing")
        first_pid = done["output"]["pid"]
        code, run2 = call(port, "POST", "/run", {"input": {"text": "otra"}, "policy": {"executionTimeout": 20000}})
        check(wait(port, run2["id"], {"COMPLETED"})["output"]["pid"] == first_pid, "handler stays loaded between jobs")

        code, bad = call(port, "POST", "/run", {"input": {"fail": True}, "policy": {"executionTimeout": 20000}})
        failed = wait(port, bad["id"], {"COMPLETED", "FAILED"})
        check(failed["status"] == "FAILED" and "boom" in failed["error"], "handler error reported as FAILED")

        code, slow = call(port, "POST", "/run", {"input": {"sleep": 30}, "policy": {"executionTimeout": 2000}})
        t0 = time.time()
        timed = wait(port, slow["id"], {"TIMED_OUT", "COMPLETED", "FAILED"})
        check(timed["status"] == "TIMED_OUT" and time.time() - t0 < 10, "hard timeout stops the job")

        code, after = call(port, "POST", "/run", {"input": {"text": "nuevo"}, "policy": {"executionTimeout": 20000}})
        res = wait(port, after["id"], {"COMPLETED"})
        check(res["output"]["pid"] != first_pid, "fresh process after a timeout kill")

        code, long = call(port, "POST", "/run", {"input": {"sleep": 30}, "policy": {"executionTimeout": 60000}})
        wait(port, long["id"], {"IN_PROGRESS"})
        q1 = call(port, "POST", "/run", {"input": {"text": "a"}, "policy": {"executionTimeout": 5000}})[1]["id"]
        call(port, "POST", "/run", {"input": {"text": "b"}, "policy": {"executionTimeout": 5000}})
        check(call(port, "POST", "/run", {"input": {"text": "c"}, "policy": {"executionTimeout": 5000}})[0] == 429, "bounded queue")
        check(call(port, "POST", f"/cancel/{q1}")[1]["status"] == "CANCELLED", "queued job cancelled before start")
        call(port, "POST", f"/cancel/{long['id']}")
        check(wait(port, long["id"], {"CANCELLED", "COMPLETED"})["status"] == "CANCELLED", "running job cancelled")
        check(call(port, "GET", "/status/unknown123")[0] == 404, "unknown job is 404")
        print(f"GPU gateway protocol OK ({checks} checks)")
    finally:
        proc.kill()
        proc.wait(5)


if __name__ == "__main__":
    main()
