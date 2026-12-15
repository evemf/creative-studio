"""Bound CPU concurrency and memory of one private inference subprocess (cgroup v2)."""
import math
import os
from pathlib import Path
import subprocess
import time

CGROUP = Path("/sys/fs/cgroup")
class MemoryPressure(RuntimeError):
    pass

def memory_snapshot(root=CGROUP):
    try:
        cap = (root / "memory.max").read_text().strip()
        if cap == "max":
            return None
        current = int((root / "memory.current").read_text())
        stats = dict(line.split() for line in (root / "memory.stat").read_text().splitlines())
        working = max(0, current - int(stats.get("inactive_file", "0")))
        limit = int(cap)
        if limit <= 0:
            return None
        return {"working_bytes": working, "limit_bytes": limit}
    except (OSError, ValueError):
        return None

def memory_pressure(root=CGROUP):
    data = memory_snapshot(root)
    return data is not None and data["working_bytes"] * 100 >= data["limit_bytes"] * 90

def cpu_threads(requested, root=CGROUP):
    available = len(os.sched_getaffinity(0)) if hasattr(os,"sched_getaffinity") else (os.cpu_count() or 1)
    try:
        quota, period = (root / "cpu.max").read_text().split()
        if quota != "max":
            available = min(available, max(1, math.floor(int(quota) / int(period))))
    except (OSError, ValueError, ZeroDivisionError):
        pass
    return max(1, min(4, requested, available))

def run_bounded(cmd, *, cwd, timeout, stderr, env, root=CGROUP):
    if memory_pressure(root):
        raise MemoryPressure()
    start = time.monotonic()
    peak = 0
    with subprocess.Popen(cmd, cwd=cwd, stdout=subprocess.DEVNULL, stderr=stderr, env=env) as process:
        try:
            while True:
                data = memory_snapshot(root)
                if data:
                    peak = max(peak, data["working_bytes"])
                code = process.poll()
                if code is not None:
                    if code:
                        raise subprocess.CalledProcessError(code, cmd)
                    break
                if data and data["working_bytes"] * 100 >= data["limit_bytes"] * 90:
                    raise MemoryPressure()
                if time.monotonic() - start >= timeout:
                    raise subprocess.TimeoutExpired(cmd, timeout)
                time.sleep(.25)
        finally:
            if process.poll() is None:
                process.kill()
                process.wait()
    return {"seconds":time.monotonic()-start,"peak_bytes":peak or None}
