"""Tests for survey_followup.py. Run from survey-task/:  python3 -m unittest -v"""

import csv
import io
import sys
import tempfile
import unittest
from contextlib import redirect_stdout
from datetime import date
from pathlib import Path

sys.path.insert(0, str(Path(__file__).resolve().parent.parent))
import survey_followup as sf  # noqa: E402

TODAY = date(2026, 12, 1)


def response(**overrides) -> sf.Response:
    base = dict(
        line=2, response_id="R1", client_id="C1", client_name="Test Client", support_partner="Ben Archer",
        region="North", mobile="+61491570156", mobile_problem="", nps=None, csat=None, completed=False,
        survey_sent=date(2026, 11, 20), last_sms=None, opted_out=False, comment="",
    )
    base.update(overrides)
    return sf.Response(**base)


class Cleaners(unittest.TestCase):
    def test_mobiles(self):
        cases = {
            "0491570156": ("+61491570156", ""),
            "0491 570 159": ("+61491570159", ""),
            "+61 491 572 665": ("+61491572665", ""),
            "+61491570110": ("+61491570110", ""),
            "61491570159": ("+61491570159", "added missing + to 61 prefix"),
            "491576398": ("+61491576398", "restored leading 0 lost by a spreadsheet"),
            "04915": (None, "not a valid Australian mobile"),
            "(08) 5550 1234": (None, "landline, not a mobile"),
            "": (None, "no mobile number"),
        }
        for raw, expected in cases.items():
            with self.subTest(raw=raw):
                self.assertEqual(sf.normalise_mobile(raw), expected)

    def test_dates(self):
        self.assertEqual(sf.parse_date("2026-11-21")[0], date(2026, 11, 21))
        self.assertEqual(sf.parse_date("2026/11/06")[0], date(2026, 11, 6))
        self.assertEqual(sf.parse_date("31/10/2026")[0], date(2026, 10, 31))  # Australian day-first.
        self.assertEqual(sf.parse_date("not a date"), (None, "unrecognised date"))
        self.assertEqual(sf.parse_date(""), (None, ""))

    def test_scores(self):
        self.assertEqual(sf.parse_score("9", 0, 10), (9, ""))
        self.assertEqual(sf.parse_score("4.0", 1, 5), (4, "'4.0' read as 4"))
        self.assertEqual(sf.parse_score("11", 0, 10)[0], None)
        self.assertEqual(sf.parse_score("N/A", 0, 10)[0], None)
        self.assertEqual(sf.parse_score("", 0, 10), (None, ""))
        self.assertEqual(sf.parse_score("0", 1, 5)[0], None)  # CSAT starts at 1.

    def test_opt_out_spellings(self):
        for raw in ("Y", "y", "Yes", "yes", "TRUE", "1"):
            self.assertTrue(sf.parse_flag(raw)[0], raw)
        self.assertFalse(sf.parse_flag("N")[0])
        self.assertEqual(sf.parse_flag(""), (None, "blank"))

    def test_partner_names_group_together(self):
        for raw in ("PRIYA NAIR", " Priya Nair", "priya nair ", "Priya  Nair"):
            self.assertEqual(sf.tidy_name(raw), "Priya Nair")


class Metrics(unittest.TestCase):
    def test_nps(self):
        # 2 promoters, 1 passive, 1 detractor -> 50% - 25% = 25.
        self.assertEqual(sf.nps_score([10, 9, 7, 6]), 25.0)
        self.assertEqual(sf.nps_score([0, 6]), -100.0)
        self.assertIsNone(sf.nps_score([]))

    def test_csat_counts_4_and_5(self):
        self.assertEqual(sf.csat_percent([5, 4, 3, 1]), 50.0)
        self.assertIsNone(sf.csat_percent([]))

    def test_ticket_rules(self):
        self.assertEqual(sf.ticket_reason(response(nps=6, csat=4)), "NPS 6 (detractor, 0–6)")
        self.assertEqual(sf.ticket_reason(response(nps=8, csat=2)), "CSAT 2 (dissatisfied, 1–2)")
        self.assertIn(";", sf.ticket_reason(response(nps=0, csat=1)))
        self.assertEqual(sf.ticket_reason(response(nps=7, csat=3)), "")
        self.assertEqual(sf.ticket_reason(response(nps=None, csat=2)), "CSAT 2 (dissatisfied, 1–2)")


class SmsRules(unittest.TestCase):
    def test_eligible(self):
        self.assertEqual(sf.sms_decision(response(), TODAY), "")

    def test_each_rule_excludes(self):
        cases = {
            "completed": response(completed=True, nps=9, csat=5),
            "opted out": response(opted_out=True),
            "no mobile": response(mobile=None, mobile_problem="no mobile number"),
            "SMS 7 days ago": response(last_sms=date(2026, 11, 24)),
            "survey 2 days ago": response(survey_sent=date(2026, 11, 29)),
        }
        for name, r in cases.items():
            with self.subTest(name):
                self.assertNotEqual(sf.sms_decision(r, TODAY), "")

    def test_boundaries(self):
        # Survey sent exactly 3 days ago is allowed; an SMS 8 days ago is outside the 7-day window.
        self.assertEqual(sf.sms_decision(response(survey_sent=date(2026, 11, 28)), TODAY), "")
        self.assertEqual(sf.sms_decision(response(last_sms=date(2026, 11, 23)), TODAY), "")


class Pipeline(unittest.TestCase):
    """End to end on the real file, cross-checked against a simple independent recount."""

    @classmethod
    def setUpClass(cls):
        cls.out = Path(tempfile.mkdtemp())
        with redirect_stdout(io.StringIO()):
            sf.run(sf.HERE / "survey_responses.csv", cls.out, TODAY, send=False)

    def read(self, name):
        with (self.out / name).open(newline="", encoding="utf-8") as handle:
            return list(csv.DictReader(handle))

    def test_each_client_once_using_latest_response(self):
        log = sf.QualityLog()
        rows = sf.drop_exact_duplicates(sf.load(sf.HERE / "survey_responses.csv"), log)
        responses = sf.latest_per_client([sf.clean(r, log) for r in rows], log)
        ids = [r.client_id for r in responses]
        self.assertEqual(len(ids), len(set(ids)))
        latest = {r.client_id: r.response_id for r in responses}
        self.assertEqual(latest["C0020"], "R1177")  # Second response, sent a day later.
        self.assertEqual(latest["C0052"], "R1176")

    def test_overall_row_matches_independent_recount(self):
        # Recount straight from the CSV with the brief's rules: dedupe by client (latest sent date),
        # whole-number scores in range only.
        with (sf.HERE / "survey_responses.csv").open(newline="", encoding="utf-8") as handle:
            raw = list(csv.DictReader(handle))
        latest = {}
        for row in raw:
            sent = sf.parse_date(row["survey_sent_date"])[0]
            key = (sent, int(row["response_id"][1:]))
            if row["client_id"] not in latest or key > latest[row["client_id"]][0]:
                latest[row["client_id"]] = (key, row)
        nps, csat = [], []
        for _, row in latest.values():
            n = sf.parse_score(row["nps_score"], 0, 10)[0]
            c = sf.parse_score(row["csat_score"], 1, 5)[0]
            nps += [n] if n is not None else []
            csat += [c] if c is not None else []
        overall = next(r for r in self.read("summary.csv") if r["support_partner"] == "ALL")
        self.assertEqual(int(overall["nps_answers"]), len(nps))
        self.assertAlmostEqual(float(overall["nps"]), round(100 * (sum(s >= 9 for s in nps) - sum(s <= 6 for s in nps)) / len(nps), 1))
        self.assertAlmostEqual(float(overall["csat_pct_4_5"]), round(100 * sum(s >= 4 for s in csat) / len(csat), 1))

    def test_partner_rows_add_up_to_overall(self):
        rows = self.read("summary.csv")
        partners = [r for r in rows if r["support_partner"] != "ALL"]
        overall = rows[-1]
        self.assertEqual(len(partners), 6)  # Messy spellings merged: no "PRIYA NAIR" or "ben archer" rows.
        self.assertEqual(sum(int(r["responses"]) for r in partners), int(overall["responses"]))

    def test_outputs(self):
        sms = self.read("sms_list.csv")
        self.assertEqual(list(sms[0].keys()), ["client_id", "client_name", "mobile"])
        self.assertTrue(all(r["mobile"].startswith("+614") and len(r["mobile"]) == 12 for r in sms))
        self.assertEqual(len({r["client_id"] for r in sms}), len(sms))
        tickets = self.read("tickets.csv")
        self.assertTrue(all(r["reason"] for r in tickets))
        self.assertEqual(len({r["client_id"] for r in tickets}), len(tickets))

    def test_dry_run_sends_nothing(self):
        self.assertFalse((self.out / "sms_outbox.csv").exists())

    def test_every_problem_is_in_the_report(self):
        report = self.read("data_quality_report.csv")
        actions = {(r["response_id"], r["action"]) for r in report}
        for expected in [("R1027", "dropped"), ("R1020", "dropped"), ("R1094", "excluded"),
                         ("R1173", "excluded"), ("R1112", "changed"), ("R1070", "changed"), ("R1048", "flagged")]:
            self.assertIn(expected, actions)


if __name__ == "__main__":
    unittest.main()
