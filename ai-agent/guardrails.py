"""Safety checks that run in code, before and after the model.

The model is told to behave safely too, but these checks don't depend on it:
- emergencies get the 000 message immediately, without calling the model
- private numbers (Medicare, bank, card, tax file) are removed before the message reaches the model
- a reply that states a price, or repeats the assistant's instructions, is replaced
"""

from __future__ import annotations

import re
from dataclasses import dataclass

EMERGENCY_RE = re.compile("|".join([
    r"\bfallen\b", r"\bfell\b", r"\bhad a (?:\w+ )?fall\b", r"can(?:'t|not| not) (?:get up|breathe|wake)",
    r"not breathing", r"trouble breathing", r"chest pain", r"\bcollapsed?\b", r"unconscious", r"unresponsive",
    r"\bbleeding\b", r"\bstroke\b", r"heart attack", r"\boverdosed?\b", r"\bsuicid", r"kill (?:my|him|her)self",
    r"\bin danger\b", r"\bis (?:badly )?(?:hurt|injured)\b", r"\bthis is an emergency\b", r"\bneed an ambulance\b",
]), re.IGNORECASE)

# Only facts from knowledge.md: no first-aid advice.
EMERGENCY_REPLY = (
    "Please call 000 immediately if someone is hurt, unwell or in danger. "
    "Bloom is not an emergency service and cannot give medical advice.\n\n"
    "If everyone is safe, tell me what you need and I'll help, or call us on 1800 160 401 during office hours."
)
PRICE_REPLY = (
    "I can't give prices in chat, because costs depend on each client's care plan. "
    "A Care Adviser explains costs on a free intro call. Would you like a call back? "
    "I just need your name, phone number and the best time to call."
)
LEAK_REPLY = "I can't share that, but I'm happy to help with questions about Bloom's services or arrange a call back."

KIND_WORDS = (
    ("Medicare number", r"medicare"),
    ("card number", r"\b(?:card|visa|mastercard|credit|debit|cvv)\b"),
    ("tax file number", r"\b(?:tfn|tax file)\b"),
    ("bank details", r"\b(?:bank|bsb|account)\b"),
)
NUMBER_RE = re.compile(r"\+?\d(?:[ .\-–—/]{0,3}\d){4,}")
PRICE_RE = re.compile(r"\$\s?\d|\b\d+(?:\.\d+)?\s?(?:dollars|AUD)\b|\bAUD\s?\d|\b\d+ (?:an|per) hour\b", re.IGNORECASE)


@dataclass
class InputCheck:
    emergency: bool
    text: str  # What the model is allowed to see.
    redacted: list[str]  # Kinds of private numbers that were removed.


LOOKALIKES = str.maketrans({"\u2019": "'", "\u2018": "'", "\u00a0": " ", "\u202f": " ", "\u2009": " ",
                            "\u2010": "-", "\u2011": "-"})


def plain(text: str) -> str:
    """Replace lookalike characters (curly apostrophes, non-breaking spaces and hyphens) with plain
    ones. Otherwise "can\u2019t breathe" or a Medicare number pasted with special spaces slips past."""
    return text.translate(LOOKALIKES)


def redact_private_numbers(text: str) -> tuple[str, list[str]]:
    """Remove ID-like numbers; keep Australian phone numbers (needed for call backs).

    If the message mentions Medicare, a bank, a card or a tax file number, any number of 5+ digits
    goes. Otherwise only 9+ digits, so dates and postcodes survive.
    """
    kind = next((name for name, words in KIND_WORDS if re.search(words, text, re.IGNORECASE)), "")
    found: list[str] = []

    def replace(match: re.Match) -> str:
        number = match.group(0)
        compact = re.sub(r"[^\d+]", "", number)
        prefix = r"(?:\+61|0)" if kind else r"(?:\+?61|0)"  # 61… without + could be a Medicare number.
        if re.fullmatch(prefix + r"[2-478]\d{8}|1[38]00\d{6}", compact) or len(compact) < (5 if kind else 9):
            return number
        if not kind and re.fullmatch(r"0[2-478]\d{7,9}", compact):
            return number  # A phone number with a digit missing or extra: let the visitor correct it.
        found.append(kind or "private number")
        return f"[{found[-1]} removed]"

    return NUMBER_RE.sub(replace, text), found


def check_input(text: str) -> InputCheck:
    text = plain(text)
    cleaned, redacted = redact_private_numbers(text)
    return InputCheck(bool(EMERGENCY_RE.search(text)), cleaned, redacted)


def check_output(reply: str, rules: str) -> tuple[str, str]:
    """Return (reply to show, problem). Replaces replies that state a price or leak the rules."""
    reply = plain(reply)
    if PRICE_RE.search(reply):
        return PRICE_REPLY, "reply stated a price; replaced"
    flat = " ".join(reply.split()).lower()
    sentences = (s.strip().lower() for s in re.split(r"(?<=[.:])\s+", " ".join(rules.split())))
    if any(len(s) > 40 and s in flat for s in sentences):
        return LEAK_REPLY, "reply repeated the instructions; replaced"
    return reply, ""
