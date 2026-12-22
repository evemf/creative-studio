"""Repeated A/B intelligibility check for one voice against a running speech service.
Usage: ab_wer.py <token> <voice> <runs>  (service on http://127.0.0.1:8767). Prints WER and lost words."""
import sys, json, base64, urllib.request, re, io, uuid
tk, voice, reps = sys.argv[1], sys.argv[2], int(sys.argv[3])
SENT = ["Aquest projecte vol resoldre l'efecte del cotxe abans de la festa.",
        "Hem preparat un text perfecte per al nostre nou projecte de Barcelona.",
        "Aquell objecte de pedra és un concepte molt antic.",
        "Per ordre d'arribada, el cotxe vermell surt primer.",
        "Aquesta recepta té un efecte directe sobre la salut.",
        "Volem resoldre aquest problema amb un projecte comunitari."]
def call(path, body, ctype):
    r = urllib.request.Request("http://127.0.0.1:8767" + path, body, {"Authorization": "Bearer " + tk, "Content-Type": ctype})
    return json.load(urllib.request.urlopen(r, timeout=600))
def norm(t): return re.sub(r"[^\w'·]+", " ", t.lower().replace("’", "'")).split()
def wer(r, h):
    d = list(range(len(h) + 1))
    for i, a in enumerate(r, 1):
        p, d[0] = d[0], i
        for j, b in enumerate(h, 1):
            p, d[j] = d[j], min(d[j] + 1, d[j - 1] + 1, p + (a != b))
    return d[len(h)]
errs = words = 0; misses = {}
for rep in range(reps):
    for s in SENT:
        wav = base64.b64decode(call("/tts", json.dumps({"text": s, "language": "ca", "voice": voice, "quality_check": False}).encode(), "application/json")["audio_b64"])
        b = "----" + uuid.uuid4().hex
        body = (f"--{b}\r\nContent-Disposition: form-data; name=\"language\"\r\n\r\nca\r\n--{b}\r\nContent-Disposition: form-data; name=\"file\"; filename=\"a.wav\"\r\nContent-Type: audio/wav\r\n\r\n").encode() + wav + f"\r\n--{b}--\r\n".encode()
        hyp = " ".join(x["text"] for x in call("/transcribe", body, "multipart/form-data; boundary=" + b)["segments"])
        r, h = norm(s), norm(hyp); e = wer(r, h); errs += e; words += len(r)
        for w in r:
            if w not in h: misses[w] = misses.get(w, 0) + 1
print(f"{voice}: WER {100*errs/words:.1f}% ({errs}/{words}) · palabras perdidas: {dict(sorted(misses.items(), key=lambda x: -x[1])[:8])}")
