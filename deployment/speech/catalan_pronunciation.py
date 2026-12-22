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

# Learned words ending in a stressed -ecte/-epte (and feminine/plural forms) or -ext have an open
# [ɛ]: projecte, objecte, efecte, perfecte, respecte, aspecte, subjecte, insecte, concepte, recepta,
# excepte, text, context. espeak-ng reads most of them with a closed [e].
_LEARNED_OPEN = re.compile(r"(?<![\wÀ-ÿ·])(\w*?)([eE])(?=(?:ct|pt)(?:e|es|a)\b|xts?\b)", re.UNICODE | re.IGNORECASE)

# Whole words, lowercase key -> respelling. Case is restored on output.
_WORDS = {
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

# Accent the learned-word rule may add: lowercase/uppercase grave e.
_GRAVE = {"e": "è", "E": "È"}


def _case_like(src: str, dst: str) -> str:
    if src.isupper() and len(src) > 1:
        return dst.upper()
    if src[:1].isupper():
        return dst[:1].upper() + dst[1:]
    return dst


def respell(text: str) -> str:
    """Text for synthesis with corrected vowel quality. Idempotent; leaves other words unchanged."""
    text = unicodedata.normalize("NFC", text)
    text = _WORD_RE.sub(lambda m: _case_like(m.group(1), _WORDS[m.group(1).lower()]), text)

    def learned(m: re.Match) -> str:
        stem = m.group(1)
        # Only when the stem has no other written accent (it would carry the stress instead).
        if re.search(r"[àèéíòóú]", stem, re.IGNORECASE):
            return m.group(0)
        return stem + _GRAVE[m.group(2)]

    return _LEARNED_OPEN.sub(learned, text)
