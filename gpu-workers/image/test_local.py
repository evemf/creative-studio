"""Real inference test of the image worker (CPU). Starts the API, sends images,
measures the results. Usage: MODEL_DIR=/tmp/models python3 test_local.py
Exit code 0 = accepted. Prints the measured values used as acceptance criteria."""
import io
import os
import socket
import subprocess
import sys
import time
import http.client
import urllib.parse

import numpy as np
from PIL import Image, ImageDraw, ImageFilter

TOKEN = "t" * 40
HERE = os.path.dirname(os.path.abspath(__file__))


def free_port() -> int:
    s = socket.socket(); s.bind(("127.0.0.1", 0)); p = s.getsockname()[1]; s.close(); return p


def post(url: str, data: bytes, token: str = TOKEN):
    boundary = "----eveliax"
    body = (f"--{boundary}\r\nContent-Disposition: form-data; name=\"image\"; filename=\"i.png\"\r\nContent-Type: image/png\r\n\r\n").encode() + data + f"\r\n--{boundary}--\r\n".encode()
    target=urllib.parse.urlsplit(url)
    if target.scheme!="http" or target.hostname!="127.0.0.1" or target.username or target.password or target.fragment:raise ValueError("loopback test only")
    conn=http.client.HTTPConnection("127.0.0.1",target.port,timeout=300)
    try:
        conn.request("POST",urllib.parse.urlunsplit(("", "",target.path,target.query,"")),body=body,headers={"Content-Type":f"multipart/form-data; boundary={boundary}","Authorization":f"Bearer {token}"})
        r=conn.getresponse()
        return r.status,r.read(64*1024*1024)
    finally:conn.close()


def scene() -> Image.Image:
    """Product shot: shaded bottle on a textured, uneven studio backdrop."""
    w, h = 640, 800
    bg = Image.linear_gradient("L").resize((w, h))
    noise = Image.effect_noise((w, h), 40).convert("RGB")
    bg = Image.blend(Image.merge("RGB", [bg.point(lambda v: 160 + v // 4), bg.point(lambda v: 150 + v // 5), bg.point(lambda v: 130 + v // 6)]), noise, 0.15)
    d = ImageDraw.Draw(bg)
    for i in range(140):
        c = int(30 + i * 0.9)
        d.rounded_rectangle([250 + i // 7, 220 + i // 9, 390 - i // 7, 660], 40, fill=(c, int(c * 1.6) % 255, int(c * 0.7)))
    d.rectangle([295, 140, 345, 230], fill=(40, 40, 45))
    d.ellipse([200, 640, 440, 690], fill=(90, 85, 75))
    return bg.filter(ImageFilter.GaussianBlur(0.6))


def detail() -> Image.Image:
    img = Image.new("RGB", (512, 512), (240, 236, 228))
    d = ImageDraw.Draw(img)
    for i in range(0, 512, 16):
        d.line([(i, 0), (512 - i, 512)], fill=(30, 60, 90), width=2)
    for r in range(20, 240, 24):
        d.ellipse([256 - r, 256 - r, 256 + r, 256 + r], outline=(180, 70, 40), width=3)
    return img


def psnr(a: np.ndarray, b: np.ndarray) -> float:
    mse = np.mean((a.astype(np.float64) - b.astype(np.float64)) ** 2)
    return 99.0 if mse == 0 else 10 * np.log10(255 ** 2 / mse)


def main() -> int:
    port = free_port()
    env = dict(os.environ, WORKER_TOKEN=TOKEN)
    proc = subprocess.Popen([sys.executable, "-m", "uvicorn", "server:app", "--port", str(port), "--app-dir", HERE], env=env, stdout=subprocess.DEVNULL, stderr=subprocess.PIPE)
    base = f"http://127.0.0.1:{port}"
    ok = True
    try:
        for _ in range(60):
            try:
                conn=http.client.HTTPConnection("127.0.0.1",port,timeout=2)
                try:
                    conn.request("GET","/health");response=conn.getresponse()
                    if response.status==200:break
                finally:conn.close()
            except Exception:
                time.sleep(0.5)
        buf = io.BytesIO(); scene().save(buf, "PNG")
        st, _ = post(base + "/v1/remove-background", buf.getvalue(), token="x" * 40)
        print("auth rejected:", st == 401); ok &= st == 401
        t = time.time(); st, body = post(base + "/v1/remove-background", buf.getvalue())
        a = np.asarray(Image.open(io.BytesIO(body)))[..., 3] if st == 200 else None
        inside = float(a[300:620, 280:360].mean()) if a is not None else 0
        outside = float(np.concatenate([a[:100, :120].ravel(), a[:100, -120:].ravel(), a[-80:, :100].ravel()]).mean()) if a is not None else 255
        print(f"remove-background: {st} in {time.time() - t:.1f}s · alpha subject={inside:.0f} background={outside:.0f}")
        ok &= st == 200 and inside > 200 and outside < 40
        if a is not None:
            Image.open(io.BytesIO(body)).save(os.environ.get("OUT_DIR", "/tmp") + "/worker-cutout.png")
        hi = detail(); lo = hi.resize((128, 128), Image.BICUBIC)
        buf = io.BytesIO(); lo.save(buf, "PNG")
        t = time.time(); st, body = post(base + "/v1/upscale?scale=4", buf.getvalue())
        if st == 200:
            up = Image.open(io.BytesIO(body)).convert("RGB")
            bic = lo.resize((512, 512), Image.BICUBIC)
            p_esr, p_bic = psnr(np.asarray(up), np.asarray(hi)), psnr(np.asarray(bic), np.asarray(hi))
            print(f"upscale x4: {st} {up.size} in {time.time() - t:.1f}s · PSNR Real-ESRGAN {p_esr:.2f} dB vs bicubic {p_bic:.2f} dB")
            up.save(os.environ.get("OUT_DIR", "/tmp") + "/worker-upscale.png")
            ok &= up.size == (512, 512) and p_esr > p_bic - 1.0
        else:
            print("upscale failed", st, body[:200]); ok = False
    finally:
        proc.terminate(); proc.wait(10)
    print("ACEPTADO" if ok else "RECHAZADO")
    return 0 if ok else 1


if __name__ == "__main__":
    sys.exit(main())
