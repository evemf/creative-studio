"""Catalan pronunciation corrections applied to the text a voice reads (never to subtitles).

Both Catalan engines read standard orthography: Piper through espeak-ng and Matxa-TTS v2 from
graphemes. Orthography does not mark the open/closed quality of most stressed e/o, and espeak-ng's
Catalan rules get some frequent words wrong. Writing the diacritic the standard (central) form
would carry if it were marked (è/ò open, é/ó closed) fixes the vowel for both engines without
changing stress, since every respelling marks the syllable that is already stressed.

Only confirmed errors are listed: each entry was checked against the espeak-ng output of the
deployed voices and against the central-Catalan norm. Words espeak already reads correctly are
left alone (respelling can have side effects, e.g. «resòldre» loses its voiced [z]).
"""
import re
import unicodedata

# Whole words, lowercase key -> respelling. Case is restored on output.
_WORDS = {
    # Restrict learned-word corrections to known lexical families.
    **{stem + ending: stem[:-1] + "è" + ending
       for stem, endings in (("proje", ("cte", "ctes")), ("obje", ("cte", "ctes")), ("efe", ("cte", "ctes")), ("perfe", ("cte", "ctes", "cta", "ctes")), ("respe", ("cte", "ctes")), ("aspe", ("cte", "ctes")), ("subje", ("cte", "ctes")), ("inse", ("cte", "ctes")), ("conce", ("pte", "ptes")), ("rece", ("pta", "ptes")), ("exce", ("pte",)), ("te", ("xt", "xts")), ("conte", ("xt", "xts")))
       for ending in endings},
    # closed [e]: demonstratives (espeak: open)
    "aquest": "aquést", "aquests": "aquésts",
    "aquell": "aquéll", "aquells": "aquélls", "aquella": "aquélla", "aquelles": "aquélles",
    # open [ɛ] / [ɔ] (espeak: closed)
    "festa": "fèsta", "festes": "fèstes",
    "pedra": "pèdra", "pedres": "pèdres",
    "cotxe": "còtxe", "cotxes": "còtxes",
    "ordre": "òrdre", "ordres": "òrdres",
}
_WORD_RE = re.compile(r"(?<![\w·])(" + "|".join(sorted(_WORDS, key=len, reverse=True)) + r")(?![\w·])", re.IGNORECASE | re.UNICODE)

def _case_like(src: str, dst: str) -> str:
    if src.isupper() and len(src) > 1:
        return dst.upper()
    if src[:1].isupper():
        return dst[:1].upper() + dst[1:]
    return dst


def respell(text: str) -> str:
    """Text for synthesis with corrected vowel quality. Idempotent; leaves other words unchanged."""
    text = unicodedata.normalize("NFC", text)
    return _WORD_RE.sub(lambda m: _case_like(m.group(1), _WORDS[m.group(1).lower()]), text)
