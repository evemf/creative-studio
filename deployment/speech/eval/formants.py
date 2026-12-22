"""F1/F2 of the stressed vowel (highest-energy voiced window) by LPC, for open/closed vowel checks.
Usage: formants.py file.wav [...] -> TSV file<TAB>F1<TAB>F2 (Hz)."""
import sys, os
import numpy as np
import soundfile as sf


def lpc(x, order):
    r = np.correlate(x, x, "full")[len(x) - 1:len(x) + order]
    a, e = np.zeros(order + 1), r[0]
    a[0] = 1.0
    for i in range(1, order + 1):
        k = -(r[i] + a[1:i] @ r[i - 1:0:-1]) / e
        a[1:i + 1] = a[1:i + 1] + k * np.r_[a[i - 1:0:-1], 1.0]
        e *= 1 - k * k
    return a


def formants(path):
    x, sr = sf.read(path, dtype="float64")
    if x.ndim > 1:
        x = x.mean(axis=1)
    if sr != 11025:  # LPC on a 0–5.5 kHz band, where F1/F2 live
        n = int(len(x) * 11025 / sr)
        x = np.interp(np.linspace(0, len(x) - 1, n), np.arange(len(x)), x)
        sr = 11025
    w = int(0.03 * sr)
    hop = w // 2
    frames = [x[i:i + w] for i in range(0, len(x) - w, hop)]
    rms = np.array([np.sqrt(np.mean(f ** 2)) for f in frames])
    zcr = np.array([np.mean(np.abs(np.diff(np.sign(f)))) / 2 for f in frames])
    voiced = (rms > 0.35 * rms.max()) & (zcr < 0.15)
    best = np.argsort(rms * voiced)[::-1][:5]  # five strongest voiced frames (the stressed nucleus)
    f1s, f2s = [], []
    for i in best:
        f = frames[i] * np.hamming(w)
        f = np.append(f[0], f[1:] - 0.63 * f[:-1])
        roots = [r for r in np.roots(lpc(f, 12)) if np.imag(r) > 0]
        fr = sorted(a for a, b in ((np.angle(r) * sr / (2 * np.pi), -sr / np.pi * np.log(abs(r))) for r in roots) if a > 200 and b < 400)
        if len(fr) >= 2:
            f1s.append(fr[0]); f2s.append(fr[1])
    return (round(float(np.median(f1s))), round(float(np.median(f2s)))) if f1s else (0, 0)


for p in sys.argv[1:]:
    f1, f2 = formants(p)
    print(f"{p}\t{f1}\t{f2}", flush=True)
