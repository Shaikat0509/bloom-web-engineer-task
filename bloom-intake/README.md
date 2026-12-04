# Bloom Intake Form (plugin) — v1.1.0

The new-client intake form for Bloom Home Services (a fictional company). Put the
`[bloom_intake]` shortcode on a page, normally "Get Started". Each enquiry is:

1. checked on the server,
2. saved to the `{prefix}bloom_enquiries` table,
3. emailed to the intake team,
4. sent to HubSpot as a contact, in the background.

Admins see the enquiries under **Enquiries** in wp-admin and can export them as CSV.

- **Requires:** WordPress 6.4+ and PHP 8.1+. Tested on WordPress 7.1.5 with PHP 8.1.34.
- **Every fix:** [CHANGELOG.md](CHANGELOG.md) lists all 30 changes, most serious first.
  This README covers setup, the decisions I made and what's still left to do.

---

## The client's complaints: where each one is fixed

| Complaint | Cause | Fix |
|---|---|---|
| "The form appears at the top of the page, above the heading." | The shortcode printed its HTML instead of returning it. | #11 |
| "A few phone numbers in the admin list look wrong." | The `phone` column was a number type (`int(11)`), so leading zeros, spaces and `+61` broke it. | #12 |
| "The site feels slow, even on pages without the form." | The table check ran on every request, and jQuery from a CDN plus a missing script loaded on every page. | #13, #14 |
| "Our team stopped getting the new-enquiry emails after we installed an SMTP plugin." | The plugin used PHP `mail()`, which skips SMTP plugins. | #8 |
| "When HubSpot had an outage, clients saw an error page and their enquiry was lost." | HubSpot was called while the visitor waited, and any error stopped the page. | #7 (and #16) |

I fixed these first, together with the security holes (#1–#6, #9, #10) and the Funding type
feature (#30).

**Beyond the brief:** pagination (#19), translations (#23), accessibility (#25), a spam
honeypot (#27) and timezone-correct dates (#28) are extra improvements. Nobody asked for them,
but they fall under "reliability and best practice".

---

## Setup

1. Copy the `bloom-intake` folder into `wp-content/plugins/` and activate it. Activation
   creates the table.
2. Add the configuration below to `wp-config.php`.
3. Put `[bloom_intake]` on the Get Started page.

### Configuration (`wp-config.php`)

| Constant | Required? | What it does |
|---|---|---|
| `BLOOM_HUBSPOT_TOKEN` | For the HubSpot sync | A HubSpot private-app token with the scopes `crm.objects.contacts.read` and `crm.objects.contacts.write`. Read it from the server environment, not from code: `define( 'BLOOM_HUBSPOT_TOKEN', getenv( 'HUBSPOT_ACCESS_TOKEN' ) ?: '' );`. Without it, enquiries are still saved and emailed, and the missing sync is logged. |
| `BLOOM_NOTIFY_EMAIL` | No | Who receives new-enquiry emails. Default: `intake@bloomhomeservices.example`. |
| `BLOOM_INTAKE_KEEP_DATA` | No | Set to `true` before deleting the plugin to keep the enquiries table (see "Uninstalling"). |

**Leaked token:** the old token was hard-coded in the plugin, so treat it as leaked and
**revoke it in HubSpot** (fix #4). I removed it from the code and didn't copy it anywhere.

### Hooks for developers

| Hook | Type | Use |
|---|---|---|
| `bloom_intake_notify_email` | filter | Change the notification recipient. |
| `bloom_intake_admin_per_page` | filter | Rows per page in the admin list (default 20). |
| `bloom_intake_hubspot_sync_failed` | action | Runs when HubSpot sync gives up for an enquiry, so you can alert someone. |
| `bloom_intake_spam_blocked` | action | Runs when the honeypot blocks a submission, so you can count spam. |

### Production checklist

- **Run WP-Cron from a real system cron.** The HubSpot sync and its retries run on WP-Cron.
  On a quiet site WP-Cron only runs when someone visits, so syncs can wait. Add
  `define( 'DISABLE_WP_CRON', true );` and call `wp cron event run --due-now` every minute.
- **Don't cache the Get Started page** in a page cache or CDN. The form carries a security
  token (nonce) that expires. A cached copy would serve an expired token, and visitors
  would see "Your session expired".
- **Check the database timezone** with `SELECT @@global.time_zone;`. It should be UTC
  (see decision 7).
- **Check the From address.** The plugin sends mail through `wp_mail()`, so the site's SMTP
  plugin delivers it. Make sure the plugin's From address is set.
- **Revoke the old HubSpot token** (see Setup above).

---

## Decisions and assumptions

The brief asks for unclear points to be decided and written down. These are mine.

1. **Postcode is required**, as 4 digits. The original column allowed it to be empty. Bloom
   serves particular areas, so a callback without a postcode isn't useful.
2. **Phone numbers must be Australian** (mobile or landline). They're stored as
   `+61XXXXXXXXX`. Spaces, dashes, brackets, `0…` and `+61…` are all accepted.
3. **Broken old phone numbers are never guessed.** A 9-digit value had only its leading 0
   dropped, so it's repaired automatically (`412345678` → `+61412345678`). Values that lost
   digits (`412`, or `2147483647` from an overflowed `+61` number) are flagged in the admin
   list as "incomplete — please confirm with client". Ringing a guessed number could reach a
   stranger.
4. **Only Administrators can see enquiries** (`manage_options`). Editors are blocked as well,
   because the data is personal. If Bloom wants intake staff to have access without full
   admin rights, the next step is a custom `bloom_view_enquiries` capability.
5. **Funding type is required when Funding status is "Approved"**, and discarded for any
   other status. Without JavaScript the field stays visible with a hint, and the server
   applies the same rule.
6. **Old rows aren't rewritten.** The old form always sent "Support at Home" as the funding
   type. The admin list and CSV only show the type for Approved rows, so that bad value is
   hidden, but the stored data is left alone.
7. **Dates are stored in UTC** and shown in the site's timezone (Settings → General). Old
   rows were filled by the database's own clock. This assumes the live database runs in UTC,
   as most hosts do. If it doesn't, older enquiries show shifted by that offset.
8. **HubSpot receives contact details only**: email, first name, last name, phone, and
   postcode (as `zip`). Funding status, funding type and call time would need custom
   properties created in HubSpot first.
9. **Name splitting is a best guess.** The form has one "Full name" field, so the last word
   becomes the surname: "Mary Anne Smith" → "Mary Anne" / "Smith". Surnames like "van der
   Berg" may need correcting in HubSpot. Separate first-name and last-name fields would fix
   this properly.
10. **Returning clients update their existing HubSpot contact**, matched by email, instead of
    failing with "already exists" (#16).
11. **HubSpot retries:** temporary failures (network error, 429, 5xx) are retried after
    1 min, 5 min, 15 min and 1 h, so 5 attempts in all. Permanent errors (400, 401, 403)
    aren't retried, because retrying can't fix them. Every failure is logged by enquiry ID,
    with HubSpot's own error message capped at 200 characters, and the visitor never sees it.
12. **No CAPTCHA.** Spam is stopped with a honeypot, a hidden field that bots fill in. Most of
    Bloom's visitors are older, and CAPTCHAs are a known barrier for them. A honeypot stops
    ordinary bots, not a determined attacker. If spam gets through, add per-IP rate limiting
    or Cloudflare Turnstile.
13. **Browser pop-up validation is off** (`novalidate`). Errors come only from the server, as
    messages next to each field plus a summary that links to the fields. Browser pop-ups
    disappear quickly and screen readers don't read them reliably. `required` stays on the
    fields so assistive technology still knows which are required.
14. **The JavaScript file was missing from the test pack.** The original plugin loaded a
    `bloom-intake.js` that didn't exist, so it returned 404 on every page. I removed that
    reference in #14. #30 adds a new, small `bloom-intake.js` (vanilla JS, about 1.8 KB),
    loaded with `defer` and only on pages with the form.
15. **Stored values stay in English** (for example `Approved`) so the data and HubSpot stay
    consistent. Only the labels people see are translatable. Log messages are for
    developers and stay in English.
16. **The commented-out original code is kept on purpose.** Each problem is kept under a
    `// [ORIGINAL] …` comment, directly above its replacement in a
    `// Shariful [FIX #n] START … END` block. The `n` matches the CHANGELOG entry, so a
    reviewer can see each before/after side by side during the walkthrough. When my own
    earlier fix was later replaced, it's marked `[ORIGINAL, superseded by FIX #n]`.
    Git history has the same information commit by commit.

---

## Uninstalling

- **Deactivate:** nothing is deleted.
- **Delete** (Plugins → Delete): `uninstall.php` drops the enquiries table, deletes the
  plugin's two options (`bloom_intake_db_version`, `bloom_intake_legacy_phones_repaired`) and
  cancels any queued HubSpot jobs. On a multisite network this happens on every site.
- **Keep the data on delete:** add `define( 'BLOOM_INTAKE_KEEP_DATA', true );` to
  `wp-config.php` first.

## Translations

The text domain is `bloom-intake`. The template is
[`languages/bloom-intake.pot`](languages/bloom-intake.pot), regenerated with
`wp i18n make-pot`. Put translations in `languages/` or `wp-content/languages/plugins/`
(for example, using Loco Translate).

---

## How it was tested

Everything was tested by hand on a local Docker site (WordPress 7.1.5, PHP 8.1, MariaDB 11,
Mailpit for email). There are no automated tests yet.

| What | How |
|---|---|
| Form submissions and attacks | curl: valid, invalid and forged requests, missing security token, SQL-injection and XSS payloads, honeypot. |
| Emails | Read back through Mailpit's API. |
| HubSpot | Live calls to a free developer test account: new and returning clients (upsert), plus the real 401 (bad token) and 409 (old create-only call). Stubbed responses: a network timeout (retried with back-off) and a 400 (logged, not retried). 429 and 5xx use the same retry path as the timeout but weren't stubbed separately. |
| Database query count | MariaDB general query log, before and after #13. |
| Browser | In-app browser at mobile size: Funding type toggle, keyboard focus, label clicks, error-summary links. |
| Uninstall | WP-CLI `plugin uninstall --skip-delete`. |
| Code checks | `php -l` and `node --check` after every change. |

### Local development (repo root)

- **Start:** `sh dev/setup.sh` the first time, then `docker compose up -d`
- **Site:** <http://localhost:8090>. Emails go to Mailpit at <http://localhost:8035>.
- **WP-CLI:** `docker compose run --rm cli wp …`
- **HubSpot token:** put it in the git-ignored `.env` (copy `.env.example`).
- **Local-only helpers:** `dev/mu-plugins/` routes mail to Mailpit and fixes WP-Cron inside
  Docker. These aren't part of the plugin.

---

## Not done yet / what I'd do next

- **Automated tests:** PHPUnit for validation, phone normalisation, the funding rules and the
  CSV escaping.
- **Coding standards:** run PHPCS with the WordPress Coding Standards in CI.
- **Admin access:** a custom capability for intake staff (decision 4).
- **Admin list table:** move it to `WP_List_Table` for sortable columns, bulk actions and
  per-enquiry delete. Deleting individual enquiries also matters for privacy requests.
- **Privacy tools:** connect to WordPress's personal-data export and erase tools.
- **HubSpot fields:** create custom properties for funding status, funding type and call time
  and sync them (decision 8).
- **Duplicate form on one page:** if `[bloom_intake]` were placed twice on the same page, the
  field `id`s would repeat. It's only used once today.

---

## Original README (from the test pack)

Kept unchanged for reference.

> # Bloom Intake Form (plugin)
>
> Live on the Bloom Home Services website (fictional company).
> Shortcode: `[bloom_intake]` — placed on the "Get Started" page.
>
> Complaints the client has passed on:
> - "Sometimes the form appears at the top of the page, above the heading."
> - "A few phone numbers in the admin list look wrong."
> - "The site feels slow, even on pages without the form."
> - "Our team stopped getting the new-enquiry emails after we installed an SMTP plugin."
> - "When HubSpot had an outage last month, clients saw an error page and their enquiry was lost."
>
> Your task is described in the brief. Do not use any real client data.
