#!/usr/bin/env python3
"""Reproducible build of the self-hosted typefaces used by Design Studio.

Downloads the SIL OFL 1.1 families from github.com/google/fonts, verifies the
SHA-256 recorded in fonts/manifest.json (first run records them), creates
static instances at the weights the editor uses (400/600/800), subsets them to
Latin + Latin Extended-A (Spanish, Catalan incl. l·l, English, French...),
and writes:
  public/fonts/<key>-<weight>.woff2  browser editor and previews (CSP 'self')
  fonts/<key>-<weight>.ttf           server renderer (PHP GD + FreeType)
  fonts/licenses/<family>-OFL.txt    licence text that must ship with them

Development tool only: production needs no Python. Requirements:
  pip install fonttools==4.* brotli requests==2.32.5
Usage: python3 bin/build-fonts.py [--verify]
"""
import hashlib
import io
import json
import sys
import urllib.parse
import requests
from pathlib import Path

from fontTools import subset
from fontTools.ttLib import TTFont
from fontTools.varLib import instancer

ROOT = Path(__file__).resolve().parent.parent
BASE = "https://raw.githubusercontent.com/google/fonts/main/ofl/"
# key: (family label, directory, {weight: file}, extra fixed axes)
FAMILIES = {
    "modern": ("Inter", "inter", {0: "Inter[opsz,wght].ttf"}, {"opsz": 32}),
    "editorial": ("Fraunces", "fraunces", {0: "Fraunces[SOFT,WONK,opsz,wght].ttf"}, {"opsz": 72, "SOFT": 0, "WONK": 0}),
    "impact": ("Archivo Black", "archivoblack", {400: "ArchivoBlack-Regular.ttf"}, {}),
    "rounded": ("Nunito", "nunito", {0: "Nunito[wght].ttf"}, {}),
    "classic": ("Playfair Display", "playfairdisplay", {0: "PlayfairDisplay[wght].ttf"}, {}),
    "condensed": ("Oswald", "oswald", {0: "Oswald[wght].ttf"}, {}),
    "mono": ("Space Mono", "spacemono", {400: "SpaceMono-Regular.ttf", 700: "SpaceMono-Bold.ttf"}, {}),
    "script": ("Caveat", "caveat", {0: "Caveat[wght].ttf"}, {}),
    "grotesk": ("Space Grotesk", "spacegrotesk", {0: "SpaceGrotesk[wght].ttf"}, {}),
    "display": ("DM Serif Display", "dmserifdisplay", {400: "DMSerifDisplay-Regular.ttf"}, {}),
    "expressive": ("Bricolage Grotesque", "bricolagegrotesque", {0: "BricolageGrotesque[opsz,wdth,wght].ttf"}, {"opsz": 96, "wdth": 100}),
}
WEIGHTS = (400, 600, 800)
# Basic Latin, Latin-1, Latin Extended-A, general punctuation, currency, arrows used in copy.
UNICODES = list(range(0x20, 0x7F)) + list(range(0xA0, 0x180)) + list(range(0x2010, 0x2070)) + \
    [0x20AC, 0x2122, 0x2190, 0x2192, 0x2191, 0x2193, 0x2713, 0x2022, 0x00B7, 0x0131, 0x02C6, 0x02DC]


def fetch(url: str) -> bytes:
    parsed=urllib.parse.urlsplit(url)
    if parsed.scheme!="https" or parsed.netloc!="raw.githubusercontent.com" or not parsed.path.startswith("/google/fonts/main/ofl/") or parsed.query or parsed.fragment:
        raise ValueError("unapproved font source")
    with requests.Session() as session:
        session.trust_env=False
        with session.get("https://raw.githubusercontent.com"+parsed.path,timeout=(10,60),allow_redirects=False,stream=True) as response:
            if response.status_code!=200:raise RuntimeError("font source unavailable")
            data=response.raw.read(32*1024*1024+1,decode_content=True)
            if len(data)>32*1024*1024:raise RuntimeError("font download too large")
            return data


def main() -> int:
    verify_only = "--verify" in sys.argv
    manifest_path = ROOT / "fonts" / "manifest.json"
    manifest = json.loads(manifest_path.read_text()) if manifest_path.exists() else {"sources": {}, "outputs": {}}
    if verify_only:
        bad = [p for p, digest in manifest["outputs"].items() if hashlib.sha256((ROOT / p).read_bytes()).hexdigest() != digest]
        print("Fuentes íntegras" if not bad else "Fuentes alteradas: " + ", ".join(bad))
        return 1 if bad else 0
    (ROOT / "public" / "fonts").mkdir(parents=True, exist_ok=True)
    (ROOT / "fonts" / "licenses").mkdir(parents=True, exist_ok=True)
    outputs = {}
    for key, (label, folder, files, axes) in FAMILIES.items():
        lic = fetch(BASE + folder + "/OFL.txt")
        (ROOT / "fonts" / "licenses" / f"{folder}-OFL.txt").write_bytes(lic)
        sources = {}
        for w, name in files.items():
            raw = fetch(BASE + folder + "/" + urllib.parse.quote(name))
            digest = hashlib.sha256(raw).hexdigest()
            known = manifest["sources"].get(folder + "/" + name)
            if known and known != digest:
                raise SystemExit(f"SHA-256 distinto para {name}: revisa el origen antes de aceptar la nueva versión")
            manifest["sources"][folder + "/" + name] = digest
            sources[w] = raw
        for weight in WEIGHTS:
            if 0 in sources:
                font = TTFont(io.BytesIO(sources[0]))
                limits = {a.axisTag: (a.minValue, a.maxValue) for a in font["fvar"].axes}
                pins = {}
                for tag, (lo, hi) in limits.items():
                    value = weight if tag == "wght" else axes.get(tag, font["fvar"].axes[[a.axisTag for a in font["fvar"].axes].index(tag)].defaultValue)
                    pins[tag] = max(lo, min(hi, value))
                font = instancer.instantiateVariableFont(font, pins)
            else:
                nearest = min(sources, key=lambda w: abs(w - weight))
                font = TTFont(io.BytesIO(sources[nearest]))
            opts = subset.Options()
            opts.layout_features = ["kern", "liga", "calt", "ccmp", "locl", "mark", "mkmk", "tnum", "lnum"]
            opts.name_IDs = ["*"]
            opts.notdef_outline = True
            sub = subset.Subsetter(opts)
            sub.populate(unicodes=UNICODES)
            sub.subset(font)
            ttf = ROOT / "fonts" / f"{key}-{weight}.ttf"
            font.flavor = None
            font.save(ttf)
            font.flavor = "woff2"
            woff = ROOT / "public" / "fonts" / f"{key}-{weight}.woff2"
            font.save(woff)
            for p in (ttf, woff):
                outputs[str(p.relative_to(ROOT))] = hashlib.sha256(p.read_bytes()).hexdigest()
        print(f"{key}: {label}")
    manifest["outputs"] = outputs
    manifest["origin"] = "https://github.com/google/fonts (SIL Open Font License 1.1)"
    manifest_path.write_text(json.dumps(manifest, indent=1, sort_keys=True) + "\n")
    return 0


if __name__ == "__main__":
    sys.exit(main())
