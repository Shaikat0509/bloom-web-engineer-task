# Survey follow-up script (Part 3)

`survey_followup.py` reads `survey_responses.csv`, cleans it, and works out three things:

- **Scores per support partner:** NPS and CSAT for each partner, plus an overall row.
- **Tickets:** which responses need a follow-up ticket, and why.
- **SMS reminders:** which clients should get a reminder to complete the survey.

It also writes a data quality report listing every row it dropped, changed, excluded or flagged,
and why. "Today" is **1 December 2026**, as the brief says.

**It runs as a dry run by default:** it shows what it would send and sends nothing.

## How to run

You need Python 3.9 or newer. It uses only the standard library, so there's nothing to install.

```bash
cd survey-task
python3 survey_followup.py                  # dry run (default): writes the reports, sends nothing
python3 survey_followup.py --send           # also "sends" the reminders to output/sms_outbox.csv
python3 survey_followup.py --today 2026-12-10 --input other.csv --output-dir /tmp/out
python3 -m unittest discover -s tests -v    # 17 tests
```

**About `--send`:** there's no real SMS provider, as the brief asks. `--send` writes each
message to `output/sms_outbox.csv` instead. A real provider would only need its own class with
the same `send(to, message)` method as `OutboxSender`.

## Outputs (`output/`)

| File | Contents |
|---|---|
| `summary.csv` | For each support partner and for `ALL`: number of responses, NPS (with promoter, passive and detractor counts), and CSAT % (share scoring 4–5). The answer counts are separate columns, because a few responses have only one valid score. |
| `tickets.csv` | One row per response that needs a ticket, with the reason (for example "NPS 3 (detractor, 0–6); CSAT 2 (dissatisfied, 1–2)") and the client's comment. |
| `sms_list.csv` | `client_id`, `client_name`, `mobile` in `+61` format. |
| `data_quality_report.csv` | Every dropped, changed, excluded or flagged row: CSV line number, response, client, field, original value, new value and reason. |
| `dry_run_console.txt` | What the dry run printed: the summary, the notable data problems and the reminders it would send. |

### Results for the provided file

182 rows were read. After removing duplicates and older responses there are **175 clients**,
of whom **112 answered** the survey.

| Support partner | Responses | NPS | CSAT (4–5) |
|---|---:|---:|---:|
| Ben Archer | 18 | 29.4 | 66.7 % |
| Grace Liu | 19 | 15.8 | 57.9 % |
| Leah Morgan | 25 | 40.0 | 68.0 % |
| Priya Nair | 15 | 40.0 | 66.7 % |
| Sam Okafor | 22 | 57.1 | 86.4 % |
| Tom Walsh | 13 | 33.3 | 69.2 % |
| **All** | **112** | **36.7** | **69.6 %** |

The run produced **25 tickets** and **36 SMS reminders**. The data quality report has
**162 entries**: 7 rows dropped, 99 values changed, 29 excluded and 27 flagged.

## Data problems found and what the script does

| Problem in the data | What the script does |
|---|---|
| 5 rows appear twice, identical (R1010, R1027, R1028, R1030, R1172) | Drops the second copy. |
| 2 clients answered twice (C0020: R1020 then R1177; C0052: R1052 then R1176) | Keeps the latest one and drops the older one (see assumption 1). |
| Partner names with different case or extra spaces: `PRIYA NAIR`, `ben archer`, `Ben Archer `, ` Grace Liu` | Tidies them so each partner gets one row in the summary. Regions `SOUTH` and `north` are tidied the same way. |
| 9 different phone formats | Converts every valid mobile to `+614XXXXXXXX` (see assumption 4). |
| Phones that aren't mobiles: `04915` (too short), `(08) 5550 1234` (landline), one blank | No SMS for these clients. |
| Dates written `31/10/2026` and `2026/11/06` | Converts them (see assumption 5). |
| NPS `11` (out of range) and NPS `N/A` | Leaves them out of NPS. Their CSAT still counts, so R1173 (CSAT 2) still gets a ticket. |
| CSAT `4.0` | Reads it as 4. |
| R1130 is marked not completed but has scores (9 and 4) | Treats it as completed, because it was clearly answered. |
| R1079 is marked completed but its NPS is blank | Uses its CSAT and flags the missing NPS. |
| Opt-out written 7 ways: `Y`, `y`, `Yes`, `yes`, `TRUE`, `1`, and blank | All the "yes" forms count as opted out. Blank: see assumption 3. |
| R1048 scores NPS 10 with the comment "Honestly the worst month we've had, nobody returns calls" | Flags it for a person to check. A score may have been entered the wrong way round, but the script doesn't change scores or invent tickets. |
| Many clients share a mobile number | Flags them when both are on the SMS list (see assumption 7). |

## Assumptions

1. **"Latest response" means the latest `survey_sent_date`.** There's no answered-on date in the
   file. If two responses have the same date, the higher response number wins. In both cases
   this picks the second answer, and R1177's comment even starts "Second response".
2. **Response counts:** a client counts as a response if their latest survey has at least one
   valid score. NPS uses only valid NPS answers (0–10). CSAT % uses only valid CSAT answers
   (1–5) and is the share scoring 4–5. Figures are rounded to one decimal place.
3. **A blank opt-out means "not opted out".** The column records opt-outs, and 56 rows in the file are
   blank (53 after removing the duplicate copies). Treating blank as opted out would quietly drop
   most reminders. Every blank that was read this way is logged. If Bloom's CRM uses blank to mean "unknown", change one line in `clean()`.
4. **Mobiles:** valid means `04XXXXXXXX`, `+614XXXXXXXX` or `614XXXXXXXX`, with spaces and
   brackets ignored. A 9-digit number starting with 4 is treated as a mobile whose leading 0 was
   lost when a spreadsheet stored it as a number, and it's restored and logged. Landlines and
   short numbers are not valid mobiles.
5. **Dates with slashes are read day-first**, the Australian way, so `31/10/2026` is 31 October.
6. **The SMS date rules, counted in whole days before 1 December:**
   - **Survey sent at least 3 days ago:** sent on or before 28 November.
   - **No SMS in the last 7 days:** an SMS sent on or after 24 November (7 or fewer days ago)
     blocks a reminder. Exactly 7 days ago counts as within the window, which errs on the side of
     not messaging people too often. This decided 2 clients (C0063 and C0106).
7. **Clients who share a mobile each get their own reminder.** They're separate clients with
   their own surveys (for example a couple), but the report flags them so someone can check the
   number. The test data reuses a small set of fictional 0491 570 numbers, so this is flagged
   often here.
8. **Tickets come from each client's latest response only**, the same deduplicated data as the
   summary. A ticket is raised if NPS is 0–6 or CSAT is 1–2. Both reasons are listed when both
   apply.
9. **Clients who completed the survey aren't listed under "excluded from SMS"**, because they're
   not part of a reminder run. Every client who hadn't completed it and didn't get a reminder is
   listed with every rule that failed.
10. **The SMS text is a placeholder.** It includes the client's first name and "Reply STOP to opt
    out", which the Spam Act requires. The survey link `bloom.example/survey` is made up.

## How I checked it

- **17 unit tests** cover each cleaner (phones, dates, scores, opt-out spellings, names), the NPS,
  CSAT and ticket rules, each SMS rule including the 3-day and 7-day boundaries, and a run on the
  real file. That run checks four things:
  - each client appears once
  - the partner rows add up to `ALL`
  - the overall NPS and CSAT match a separate recount straight from the CSV
  - the dry run sends nothing
- **By hand:** I compared the SMS list, tickets and boundary rows against the raw CSV.
