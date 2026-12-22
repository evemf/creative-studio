"""Conservative, internal Piper profiles. No user-controlled synthesis parameters.

Default remains the original model until a profile passes an independent CPU
benchmark. A request always uses the same ONNX voice and the requested speed.
"""
from dataclasses import dataclass
import unicodedata


@dataclass(frozen=True)
class Profile:
    name: str
    pace: float = 1.0
    noise: float | None = None
    noise_w: float | None = None
    normalize: bool = False


BASELINE = Profile("baseline-v1")
PROFILES = {
    p.name: p for p in (
        BASELINE,
        Profile("catalan-normalized-v1", normalize=True),
        Profile("catalan-clear-v1", 1.06, 0.4, 0.3, True),
        Profile("catalan-steady-v1", 1.03, 0.2, 0.2, True),
        Profile("catalan-deliberate-v1", 1.12, 0.4, 0.2, True),
        Profile("spanish-adaptive-v1", normalize=True),
        Profile("english-adaptive-v1", normalize=True),
    )
}
# Changed only after measured calibration and an independent holdout.
# 2026-12-20, benchmark_catalan.py on CPU with Whisper small, no ASR prompting:
#   ca-ona: baseline best on calibration (7.7 % WER; every profile worse) -> stays baseline.
#   ca-pau: catalan-steady-v1 15.4 % vs baseline 23.1 % on calibration; held-out (2 runs,
#   164 words) 10.4 % vs 18.9 % WER, strict 11.6 % vs 19.5 %, RTF 0.064 vs 0.080.
#   Repeated A/B, all 16 sentences x3 (480 words): 12.9 % vs 18.1 %, strict 15.2 % vs 20.2 %.
#   Naturalness still needs a human listening check.
# Dave and Joe retain their original waveform as the initial candidate; bounded
# unprompted ASR chooses a clearer alternative only on a strict improvement.
# This is an adaptive policy, not a pre-validated new voice or a changed speaker.
ACTIVE = {"ca-ona": BASELINE.name, "ca-pau": "catalan-steady-v1",
          "es-dave": "spanish-adaptive-v1", "en-joe": "english-adaptive-v1"}
ADAPTIVE_VOICES = frozenset(("es-dave", "en-joe"))

def repair_options(voice_id, speed, speaker_id, attempt):
    base = synthesis_options(voice_id, speed, speaker_id)
    if voice_id not in ADAPTIVE_VOICES:
        return base
    # Slightly slower and lower-noise candidates; same text, weights and speaker.
    pace, noise, noise_w = ((1.08, 0.40, 0.30), (1.12, 0.25, 0.20))[min(max(attempt, 1), 2) - 1]
    return {**base, "length_scale": pace / speed, "noise_scale": noise, "noise_w_scale": noise_w}


def profile_for(voice_id: str) -> Profile:
    return PROFILES[ACTIVE.get(voice_id, BASELINE.name)]


def spoken_text(text: str, profile: Profile) -> str:
    if not profile.normalize:
        return text
    # NFC prevents decomposed accents becoming separate phonemes. The apostrophe
    # variants are typographic only; preserve elisions, middle dots, diacritics,
    # numbers, names and all punctuation that changes meaning.
    return unicodedata.normalize("NFC", text).translate({
        ord("’"): "'", ord("ʼ"): "'", ord("\u00a0"): " ", ord("\u202f"): " ",
    })


def synthesis_options(voice_id: str, speed: float, speaker_id=None) -> dict:
    p = profile_for(voice_id)
    result = {"length_scale": p.pace / speed, "speaker_id": speaker_id}
    if p.noise is not None:
        result["noise_scale"] = p.noise
    if p.noise_w is not None:
        result["noise_w_scale"] = p.noise_w
    return result
