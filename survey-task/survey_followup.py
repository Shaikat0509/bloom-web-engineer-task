#!/usr/bin/env python3
"""Bloom Home Services: survey follow-up.

Reads survey_responses.csv and writes:
  output/summary.csv              NPS, CSAT and response count per support partner, plus ALL
  output/tickets.csv              one row per response that needs a follow-up ticket, with the reason
  output/sms_list.csv             clients to send an SMS reminder to (client ID, name, +61 mobile)
  output/data_quality_report.csv  every row dropped, changed, excluded or flagged, and why

Dry run by default: it shows the reminders it WOULD send and sends nothing. --send hands the
list to an SMS sender; only a fake "outbox" sender exists (no real provider, as the brief asks).

    python3 survey_followup.py                     # dry run, today = 1 December 2026
    python3 survey_followup.py --send              # write the reminders to output/sms_outbox.csv

Python 3.9+, standard library only. Assumptions are listed in README.md.
"""

from __future__ import annotations

import argparse
import csv
import re
import sys
from collections import Counter
from dataclasses import dataclass, field
from datetime import date, datetime
from pathlib import Path

HERE = Path(__file__).resolve().parent
TODAY = date(2026, 12, 1)  # The brief: "Treat 1 December 2026 as today."

SMS_MIN_DAYS_SINCE_SURVEY = 3  # "the survey was sent at least 3 days ago"
SMS_QUIET_DAYS = 7  # "they haven't had an SMS in the last 7 days"

TRUE_WORDS = {"y", "yes", "true", "1"}
FALSE_WORDS = {"n", "no", "false", "0"}

# Words that contradict a promoter score (9–10). Used only to FLAG rows for a person to check;
# they never change a score or create a ticket on their own.
NEGATIVE_WORDS = ("worst", "nobody", "no one", "didn't turn up", "frustrat", "terrible", "awful", "never")

SMS_TEMPLATE = (
    "Hi {first_name}, it's Bloom Home Services. We'd love your feedback: please complete our "
    "short survey at bloom.example/survey. Reply STOP to opt out."
)


# --------------------------------------------------------------------------- data quality log


@dataclass
class Issue:
    line: int  # Line in the CSV file (header = line 1).
    response_id: str
    client_id: str
    action: str  # dropped | changed | excluded | flagged
    field: str
    original: str
    new: str
    reason: str


@dataclass
class QualityLog:
    issues: list[Issue] = field(default_factory=list)

    def add(self, row: "Response | dict", action: str, field_name: str, original: str, new: str, reason: str) -> None:
        get = row.get if isinstance(row, dict) else lambda k: getattr(row, k)
        self.issues.append(
            Issue(get("line"), get("response_id"), get("client_id"), action, field_name, original, new, reason)
        )


# --------------------------------------------------------------------------- field cleaners
# Each returns (clean value or None, note). A note means the value was changed or rejected.


def parse_date(raw: str) -> tuple[date | None, str]:
    """ISO dates pass; 2026/11/06 and Australian 31/10/2026 are converted; anything else is rejected."""
    text = raw.strip()
    if not text:
        return None, ""
    for fmt, note in (("%Y-%m-%d", ""), ("%Y/%m/%d", "YYYY/MM/DD converted"), ("%d/%m/%Y", "DD/MM/YYYY (Australian) converted")):
        try:
            return datetime.strptime(text, fmt).date(), note
        except ValueError:
            continue
    return None, "unrecognised date"


def normalise_mobile(raw: str) -> tuple[str | None, str]:
    """Return an Australian mobile as +614XXXXXXXX, or None with the reason it isn't one."""
    digits = re.sub(r"[\s()\-.]", "", raw.strip())
    if not digits:
        return None, "no mobile number"
    if re.fullmatch(r"04\d{8}", digits):
        return "+61" + digits[1:], ""
    if re.fullmatch(r"\+614\d{8}", digits):
        return digits, ""
    if re.fullmatch(r"614\d{8}", digits):
        return "+" + digits, "added missing + to 61 prefix"
    if re.fullmatch(r"4\d{8}", digits):
        # 9 digits starting with 4: a mobile whose leading 0 was dropped (a spreadsheet stored it as a number).
        return "+61" + digits, "restored leading 0 lost by a spreadsheet"
    if re.fullmatch(r"0[2378]\d{8}", digits):
        return None, "landline, not a mobile"
    return None, "not a valid Australian mobile"


def parse_score(raw: str, low: int, high: int) -> tuple[int | None, str]:
    """Whole-number score in [low, high]. '4.0' -> 4. Blank/N/A -> missing. Out of range -> rejected."""
    text = raw.strip()
    if text == "" or text.upper() in {"N/A", "NA", "-"}:
        return None, "" if text == "" else f"'{text}' treated as no answer"
    try:
        number = float(text)
    except ValueError:
        return None, f"'{text}' is not a number"
    if not number.is_integer():
        return None, f"{text} is not a whole number"
    value = int(number)
    if not low <= value <= high:
        return None, f"{value} is outside {low}–{high}"
    return value, "" if text == str(value) else f"'{text}' read as {value}"


def parse_flag(raw: str) -> tuple[bool | None, str]:
    text = raw.strip().lower()
    if text in TRUE_WORDS:
        return True, "" if raw == "Y" else f"'{raw}' read as Y"
    if text in FALSE_WORDS:
        return False, "" if raw == "N" else f"'{raw}' read as N"
    return None, "blank" if text == "" else f"unrecognised value '{raw}'"


def tidy_name(raw: str) -> str:
    """'  ben ARCHER ' -> 'Ben Archer' (support partner and region names)."""
    return " ".join(part.capitalize() for part in raw.split())


# --------------------------------------------------------------------------- cleaned response


@dataclass
class Response:
    line: int
    response_id: str
    client_id: str
    client_name: str
    support_partner: str
    region: str
    mobile: str | None
    mobile_problem: str
    nps: int | None
    csat: int | None
    completed: bool
    survey_sent: date | None
    last_sms: date | None
    opted_out: bool
    comment: str

    @property
    def has_score(self) -> bool:
        return self.nps is not None or self.csat is not None


def load(path: Path) -> list[dict]:
    with path.open(newline="", encoding="utf-8-sig") as handle:
        return [dict(row, line=index) for index, row in enumerate(csv.DictReader(handle), start=2)]


def drop_exact_duplicates(rows: list[dict], log: QualityLog) -> list[dict]:
    seen: set[tuple] = set()
    kept = []
    for row in rows:
        key = tuple((k, v) for k, v in row.items() if k != "line")
        if key in seen:
            log.add(row, "dropped", "(whole row)", "", "", "exact duplicate of an earlier row")
            continue
        seen.add(key)
        kept.append(row)
    return kept


def clean(row: dict, log: QualityLog) -> Response:
    for name in ("support_partner", "region"):
        tidy = tidy_name(row[name])
        if tidy != row[name]:
            log.add(row, "changed", name, row[name], tidy, "fixed case/spaces so it groups with the same name")

    mobile, problem = normalise_mobile(row["mobile"])
    if mobile and problem:
        log.add(row, "changed", "mobile", row["mobile"], mobile, problem)

    nps, nps_note = parse_score(row["nps_score"], 0, 10)
    csat, csat_note = parse_score(row["csat_score"], 1, 5)
    for name, raw, value, note in (("nps_score", row["nps_score"], nps, nps_note), ("csat_score", row["csat_score"], csat, csat_note)):
        if note and value is not None:
            log.add(row, "changed", name, raw, str(value), note)
        elif note:
            log.add(row, "excluded", name, raw, "", f"{note}; left out of the {name[:-6].upper()} figures")

    dates = {}
    for name in ("survey_sent_date", "last_sms_sent_date"):
        dates[name], note = parse_date(row[name])
        if note and dates[name]:
            log.add(row, "changed", name, row[name], dates[name].isoformat(), note)
        elif note:
            log.add(row, "excluded", name, row[name], "", note)

    completed, note = parse_flag(row["survey_completed"])
    if note and completed is not None:
        log.add(row, "changed", "survey_completed", row["survey_completed"], "Y" if completed else "N", note)
    if not completed and (nps is not None or csat is not None):
        log.add(row, "changed", "survey_completed", row["survey_completed"], "Y", "has scores, so the survey was answered")
        completed = True
    for name, value in (("nps_score", nps), ("csat_score", csat)):
        if completed and value is None and row[name].strip() == "" and (nps is not None or csat is not None):
            log.add(row, "flagged", name, "", "", "survey completed but this score is blank; the other score is still used")

    opted_out, note = parse_flag(row["sms_opt_out"])
    if note == "blank":
        log.add(row, "changed", "sms_opt_out", "", "N", "blank: no opt-out recorded, treated as not opted out")
        opted_out = False
    elif note:
        log.add(row, "changed", "sms_opt_out", row["sms_opt_out"], "Y" if opted_out else "N", note)

    comment = row["comment"].strip()
    if nps is not None and nps >= 9 and any(word in comment.lower() for word in NEGATIVE_WORDS):
        log.add(row, "flagged", "nps_score", row["nps_score"], "", f"promoter score but negative comment (\"{comment}\"); check whether the scale was misread")

    return Response(
        line=row["line"],
        response_id=row["response_id"].strip(),
        client_id=row["client_id"].strip(),
        client_name=row["client_name"].strip(),
        support_partner=tidy_name(row["support_partner"]),
        region=tidy_name(row["region"]),
        mobile=mobile,
        mobile_problem="" if mobile else problem,
        nps=nps,
        csat=csat,
        completed=bool(completed),
        survey_sent=dates["survey_sent_date"],
        last_sms=dates["last_sms_sent_date"],
        opted_out=bool(opted_out),
        comment=comment,
    )


def latest_per_client(responses: list[Response], log: QualityLog) -> list[Response]:
    """Keep each client's latest response: latest survey_sent_date, then the higher response number."""
    def order(r: Response) -> tuple:
        number = int(re.sub(r"\D", "", r.response_id) or 0)
        return (r.survey_sent or date.min, number)

    latest: dict[str, Response] = {}
    for response in responses:
        current = latest.get(response.client_id)
        if current is None or order(response) > order(current):
            latest[response.client_id] = response
    for response in responses:
        keep = latest[response.client_id]
        if response is not keep:
            log.add(response, "dropped", "(whole row)", "", "", f"older response from the same client; {keep.response_id} is the latest")
    return [r for r in responses if latest[r.client_id] is r]


# --------------------------------------------------------------------------- business rules


def nps_score(scores: list[int]) -> float | None:
    """% promoters (9–10) minus % detractors (0–6)."""
    if not scores:
        return None
    promoters = sum(1 for s in scores if s >= 9)
    detractors = sum(1 for s in scores if s <= 6)
    return round(100 * (promoters - detractors) / len(scores), 1)


def csat_percent(scores: list[int]) -> float | None:
    """% of CSAT answers scoring 4–5."""
    if not scores:
        return None
    return round(100 * sum(1 for s in scores if s >= 4) / len(scores), 1)


def summary_rows(responses: list[Response]) -> list[dict]:
    answered = [r for r in responses if r.completed and r.has_score]
    groups: dict[str, list[Response]] = {}
    for r in answered:
        groups.setdefault(r.support_partner, []).append(r)

    def row(name: str, group: list[Response]) -> dict:
        nps = [r.nps for r in group if r.nps is not None]
        csat = [r.csat for r in group if r.csat is not None]
        return {
            "support_partner": name,
            "responses": len(group),
            "nps": "" if nps_score(nps) is None else nps_score(nps),
            "promoters": sum(1 for s in nps if s >= 9),
            "passives": sum(1 for s in nps if 7 <= s <= 8),
            "detractors": sum(1 for s in nps if s <= 6),
            "nps_answers": len(nps),
            "csat_pct_4_5": "" if csat_percent(csat) is None else csat_percent(csat),
            "csat_answers": len(csat),
        }

    return [row(name, groups[name]) for name in sorted(groups)] + [row("ALL", answered)]


def ticket_reason(r: Response) -> str:
    reasons = []
    if r.nps is not None and r.nps <= 6:
        reasons.append(f"NPS {r.nps} (detractor, 0–6)")
    if r.csat is not None and r.csat <= 2:
        reasons.append(f"CSAT {r.csat} (dissatisfied, 1–2)")
    return "; ".join(reasons)


def ticket_rows(responses: list[Response]) -> list[dict]:
    rows = []
    for r in responses:
        reason = ticket_reason(r)
        if reason:
            rows.append({
                "response_id": r.response_id,
                "client_id": r.client_id,
                "client_name": r.client_name,
                "support_partner": r.support_partner,
                "nps_score": "" if r.nps is None else r.nps,
                "csat_score": "" if r.csat is None else r.csat,
                "reason": reason,
                "comment": r.comment,
            })
    return rows


def sms_decision(r: Response, today: date) -> str:
    """'' if the client should get a reminder, otherwise why not (every rule that fails)."""
    why = []
    if r.completed:
        why.append("survey already completed")
    if r.opted_out:
        why.append("opted out of SMS")
    if not r.mobile:
        why.append(r.mobile_problem)
    if r.last_sms and (today - r.last_sms).days <= SMS_QUIET_DAYS:
        days = (today - r.last_sms).days
        why.append(f"SMS already sent {r.last_sms.isoformat()} ({days} day{'' if days == 1 else 's'} ago, within {SMS_QUIET_DAYS})")
    if r.survey_sent is None:
        why.append("no valid survey sent date")
    elif (today - r.survey_sent).days < SMS_MIN_DAYS_SINCE_SURVEY:
        why.append(f"survey sent {r.survey_sent.isoformat()}, less than {SMS_MIN_DAYS_SINCE_SURVEY} days ago")
    return "; ".join(why)


def sms_rows(responses: list[Response], today: date, log: QualityLog) -> list[dict]:
    rows = []
    for r in responses:
        why = sms_decision(r, today)
        if why:
            if not r.completed:  # Completed clients are simply not part of the reminder run.
                log.add(r, "excluded", "sms", "", "", f"no SMS reminder: {why}")
            continue
        rows.append({"client_id": r.client_id, "client_name": r.client_name, "mobile": r.mobile})

    shared = Counter(row["mobile"] for row in rows)
    for row in rows:
        if shared[row["mobile"]] > 1:
            others = [o["client_id"] for o in rows if o["mobile"] == row["mobile"] and o is not row]
            r = next(x for x in responses if x.client_id == row["client_id"])
            log.add(r, "flagged", "mobile", row["mobile"], "", f"same mobile as {', '.join(others)}; still sent (separate clients), but check the number")
    return rows


# --------------------------------------------------------------------------- SMS senders


class DryRunSender:
    """Default: shows what would be sent, sends nothing."""

    name = "dry run"

    def send(self, to: str, message: str) -> None:
        print(f"  [dry run] would send to {to}: {message}")


class OutboxSender:
    """--send: records each message in output/sms_outbox.csv. A stand-in for a real SMS provider,
    which the brief says not to connect. A real one would implement the same send() method."""

    name = "outbox file"

    def __init__(self, path: Path) -> None:
        self.path = path
        self.handle = path.open("w", newline="", encoding="utf-8")
        self.writer = csv.writer(self.handle)
        self.writer.writerow(["to", "message", "queued_at"])

    def send(self, to: str, message: str) -> None:
        self.writer.writerow([to, message, datetime.now().isoformat(timespec="seconds")])

    def close(self) -> None:
        self.handle.close()


# --------------------------------------------------------------------------- main


def show(path: Path) -> str:
    """Path relative to the script folder, so console output doesn't reveal the machine's folders."""
    try:
        return str(path.resolve().relative_to(HERE))
    except ValueError:
        return str(path)


def write_csv(path: Path, rows: list[dict], headers: list[str]) -> None:
    with path.open("w", newline="", encoding="utf-8") as handle:
        writer = csv.DictWriter(handle, fieldnames=headers)
        writer.writeheader()
        writer.writerows(rows)


def run(input_path: Path, output_dir: Path, today: date, send: bool) -> int:
    log = QualityLog()
    raw = load(input_path)
    rows = drop_exact_duplicates(raw, log)
    responses = latest_per_client([clean(row, log) for row in rows], log)

    summary = summary_rows(responses)
    tickets = ticket_rows(responses)
    sms = sms_rows(responses, today, log)

    output_dir.mkdir(parents=True, exist_ok=True)
    write_csv(output_dir / "summary.csv", summary, list(summary[0].keys()))
    write_csv(output_dir / "tickets.csv", tickets, ["response_id", "client_id", "client_name", "support_partner", "nps_score", "csat_score", "reason", "comment"])
    write_csv(output_dir / "sms_list.csv", sms, ["client_id", "client_name", "mobile"])
    issues = sorted(log.issues, key=lambda i: (i.line, i.action, i.field))
    write_csv(output_dir / "data_quality_report.csv", [vars(i) for i in issues], list(Issue.__dataclass_fields__))

    # ---- console report
    print(f"Bloom survey follow-up — today = {today.isoformat()} — {'SEND' if send else 'DRY RUN (nothing is sent)'}")
    print(f"Read {len(raw)} rows from {input_path.name}; {len(responses)} clients after removing duplicates and older responses.\n")
    print("Summary (NPS = % promoters − % detractors; CSAT = % scoring 4–5):")
    print(f"  {'Support partner':16} {'Responses':>9} {'NPS':>7} {'CSAT %':>7}")
    for s in summary:
        print(f"  {s['support_partner']:16} {s['responses']:>9} {str(s['nps']):>7} {str(s['csat_pct_4_5']):>7}")
    print(f"\nTickets needed: {len(tickets)}   SMS reminders: {len(sms)}")

    counts = Counter(i.action for i in issues)
    print(f"\nData quality: {len(issues)} entries — " + ", ".join(f"{counts[a]} {a}" for a in ("dropped", "changed", "excluded", "flagged")))
    shared_mobile = [i for i in issues if i.action == "flagged" and i.reason.startswith("same mobile")]
    for i in issues:
        if i.action == "dropped" or (i.action == "flagged" and i not in shared_mobile):
            print(f"  line {i.line:>3} {i.response_id} {i.action}: {i.field} — {i.reason}")
    if shared_mobile:
        print(f"  {len(shared_mobile)} SMS clients share a mobile number with another client (flagged in the report)")
    print(f"  (all {len(issues)} entries, including changes and exclusions: {show(output_dir / 'data_quality_report.csv')})")

    sender = OutboxSender(output_dir / "sms_outbox.csv") if send else DryRunSender()
    print(f"\nSMS reminders ({sender.name}):")
    for row in sms:
        sender.send(row["mobile"], SMS_TEMPLATE.format(first_name=row["client_name"].split()[0]))
    if isinstance(sender, OutboxSender):
        sender.close()
        print(f"  {len(sms)} messages written to {show(sender.path)} (no real SMS provider is connected).")
    else:
        print("  Nothing was sent. Run with --send to queue them.")

    print(f"\nWrote {', '.join(p.name for p in sorted(output_dir.glob('*.csv')))} to {show(output_dir)}/")
    return 0


def main(argv: list[str] | None = None) -> int:
    parser = argparse.ArgumentParser(description=__doc__.split("\n\n")[0])
    parser.add_argument("--input", type=Path, default=HERE / "survey_responses.csv")
    parser.add_argument("--output-dir", type=Path, default=HERE / "output")
    parser.add_argument("--today", type=date.fromisoformat, default=TODAY, help="date to treat as today (default 2026-12-01)")
    parser.add_argument("--send", action="store_true", help="queue the SMS reminders (default: dry run, nothing sent)")
    args = parser.parse_args(argv)
    return run(args.input, args.output_dir, args.today, args.send)


if __name__ == "__main__":
    sys.exit(main())
