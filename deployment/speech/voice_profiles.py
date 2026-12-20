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
    )
}
# Changed only after measured calibration and an independent holdout.
ACTIVE = {"ca-ona": BASELINE.name, "ca-pau": BASELINE.name}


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
