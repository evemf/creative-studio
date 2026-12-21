"""Catalan grapheme frontend for Matxa-TTS v2 (central).

Copied unchanged except import paths from the BSC-LT/matxa-tts-v2 Hugging Face Space,
revision 4df758658e58420b49d6bc23533ad73d00cef6a2 (GPL-3.0; tacotron text utilities MIT,
Keith Ito). Like piper-tts, it runs only inside this isolated speech service.
"""
from . import cleaners
from .symbols import symbols_graphemes

_ID = {s: i for i, s in enumerate(symbols_graphemes)}


def to_ids(text):
    """Cleaned grapheme ids interspersed with the pad symbol, as the model was exported."""
    seq = [_ID[c] for c in cleaners.catalan_text(text) if c in _ID]
    out = [0] * (len(seq) * 2 + 1)
    out[1::2] = seq
    return out
