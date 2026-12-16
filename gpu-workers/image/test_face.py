"""Real identity-consistency test against a running worker (no images ship with the repo).

  WORKER_URL=http://127.0.0.1:7860 WORKER_TOKEN=... \
  python3 test_face.py SAME_A.jpg SAME_B.jpg OTHER.jpg

SAME_A and SAME_B must show the same real person, OTHER a different one. Use photos you
are allowed to process (e.g. public-domain official portraits). Exit 0 = accepted.
Measured 2026-12-12 on CPU (2 threads): same person 0.79 / 0.75, different 0.12 / 0.24,
threshold 0.363, ~1.3–2.8 s per request after a cold start.
"""
import json
import os
import sys
import urllib.request
import uuid


def identity(url, token, candidate, references):
    boundary = uuid.uuid4().hex
    parts = []
    for field, path in [("candidate", candidate)] + [("references", r) for r in references]:
        with open(path, "rb") as f:
            data = f.read()
        parts.append(f"--{boundary}\r\nContent-Disposition: form-data; name=\"{field}\"; filename=\"{os.path.basename(path)}\"\r\n"
                     f"Content-Type: application/octet-stream\r\n\r\n".encode() + data + b"\r\n")
    body = b"".join(parts) + f"--{boundary}--\r\n".encode()
    req = urllib.request.Request(url.rstrip("/") + "/v1/face-identity", data=body, method="POST",
                                 headers={"Authorization": "Bearer " + token, "Content-Type": "multipart/form-data; boundary=" + boundary})
    # nosemgrep: python.lang.security.audit.dynamic-urllib-use-detected.dynamic-urllib-use-detected -- manual acceptance script run by an operator against a worker URL they pass in; not deployed code.
    with urllib.request.urlopen(req, timeout=300) as r:
        return json.loads(r.read())


def main():
    if len(sys.argv) != 4:
        print(__doc__)
        return 2
    url, token = os.environ.get("WORKER_URL", "http://127.0.0.1:7860"), os.environ["WORKER_TOKEN"]
    a, b, other = sys.argv[1:]
    same = identity(url, token, b, [a])
    diff = identity(url, token, other, [a])
    s, d = same["best"]["cosine_mean"], diff["best"]["cosine_mean"]
    print(f"same={s} match={same['match']}  different={d} match={diff['match']}  threshold={same['threshold']}")
    ok = same["match"] and not diff["match"]
    print("ACEPTADO" if ok else "RECHAZADO")
    return 0 if ok else 1


if __name__ == "__main__":
    sys.exit(main())
