"""Bounded local pronunciation repair, using unprompted local transcription.

This selects between actual waveforms of the *same* speaker, not between texts.
An ASR disagreement is a proxy for intelligibility, never a naturalness rating.
No external service, reference transcript prompt or synthetic substitute is used.
"""
from dataclasses import dataclass
import re
import time
import unicodedata

MAX_TEXT = 360
MAX_AUDIO_SECONDS = 24
MAX_RETRIES = 2
SOFT_BUDGET_SECONDS = 25
NUMBERS = {str(n): w for n, w in enumerate(("zero", "un", "dos", "tres", "quatre", "cinc", "sis", "set", "vuit", "nou", "deu", "onze", "dotze", "tretze", "catorze", "quinze", "setze", "disset", "divuit", "dinou"))}


def number_words(n, language):
    es = ("cero uno dos tres cuatro cinco seis siete ocho nueve diez once doce trece catorce quince "
          "dieciséis diecisiete dieciocho diecinueve veinte veintiuno veintidós veintitrés veinticuatro "
          "veinticinco veintiséis veintisiete veintiocho veintinueve").split()
    en = ("zero one two three four five six seven eight nine ten eleven twelve thirteen fourteen fifteen "
          "sixteen seventeen eighteen nineteen").split()
    base = es if language == "es" else en
    if n < len(base):
        return base[n]
    tens = (["", "", "", "treinta", "cuarenta", "cincuenta", "sesenta", "setenta", "ochenta", "noventa"]
            if language == "es" else ["", "", "twenty", "thirty", "forty", "fifty", "sixty", "seventy", "eighty", "ninety"])
    return tens[n // 10] + ((" y " if language == "es" else " ") + base[n % 10] if n % 10 else "")


def tokens(text, language="ca"):
    text = unicodedata.normalize("NFC", text).casefold()
    if language == "ca":
        def catalan_number(match):
            n = int(match.group())
            if n < 20:
                return NUMBERS[str(n)]
            tens = ("", "", "vint", "trenta", "quaranta", "cinquanta", "seixanta", "setanta", "vuitanta", "noranta")
            unit = n % 10
            return tens[n // 10] + (("-i-" if n < 30 else "-") + NUMBERS[str(unit)] if unit else "")
        text = re.sub(r"(?<![\w.,+\-])(?:0|[1-9][0-9]?)(?!\w|[.,-][0-9])", catalan_number, text)
    if language in ("es", "en"):
        text = re.sub(r"(?<![\w.,+\-])(?:0|[1-9][0-9]?)(?!\w|[.,-][0-9])",
                      lambda m: number_words(int(m.group()), language), text)
    words = re.findall(r"[^\W_]+", text, re.UNICODE)
    if language == "ca":
        return [NUMBERS.get(word, "dos" if word == "dues" else word) for word in words]
    return words


def edit_count(a, b):
    row = list(range(len(b) + 1))
    for i, x in enumerate(a, 1):
        new = [i]
        for j, y in enumerate(b, 1):
            new.append(min(row[j] + 1, new[-1] + 1, row[j-1] + (x != y)))
        row = new
    return row[-1]


@dataclass
class RepairBudget:
    enabled: bool
    deadline: float
    remaining: int = MAX_RETRIES
    checked: int = 0
    repaired: int = 0
    unchecked: int = 0
    errors: int = 0
    words: int = 0
    retries: int = 0
    unavailable: bool = False

    @classmethod
    def for_text(cls, text, enabled):
        return cls(enabled and len(text) <= MAX_TEXT, time.monotonic() + SOFT_BUDGET_SECONDS)

    def report(self):
        status = "unavailable" if self.unavailable else "partial" if self.checked and self.unchecked else "checked" if self.checked else "not_checked"
        return {"status": status, "checked_segments": self.checked, "repaired_segments": self.repaired,
                "attempted_repairs": self.retries, "word_errors": self.errors, "reference_words": self.words,
                "method": "local-unprompted-asr-v1"}


def repair(text, original, rate, synthesize, recognize, budget, language="ca"):
    """Keep the original on ties, unavailable ASR or invalid alternative audio."""
    expected = tokens(text, language)
    if (not budget.enabled or budget.unavailable or len(expected) < 3 or
            len(original) / (rate * 2) > MAX_AUDIO_SECONDS or time.monotonic() >= budget.deadline):
        budget.unchecked += 1
        return original
    try:
        best_errors = edit_count(expected, tokens(recognize(original, rate), language))
    except Exception:
        budget.unavailable = True
        budget.unchecked += 1
        return original
    best = original
    budget.checked += 1
    budget.words += len(expected)
    # Retry only on disagreement; use the same voice, model, speed and profile.
    # A shorter, invalid or silent candidate cannot replace the original.
    while best_errors and budget.remaining and time.monotonic() < budget.deadline:
        budget.remaining -= 1
        budget.retries += 1
        try:
            candidate = synthesize()
            if not candidate or len(candidate) % 2 or not any(candidate):
                continue
            if not 0.6 <= len(candidate) / len(original) <= 1.6 or len(candidate) / (rate * 2) > MAX_AUDIO_SECONDS:
                continue
            errors = edit_count(expected, tokens(recognize(candidate, rate), language))
        except Exception:
            budget.unavailable = True
            break
        if errors < best_errors:
            best, best_errors = candidate, errors
    budget.errors += best_errors
    if best is not original:
        budget.repaired += 1
    return best
