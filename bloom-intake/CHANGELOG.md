# Changelog — Bloom Intake Form

Format per fix: **what was wrong** — why it mattered → what changed.
Ordered by severity, most serious first.

## 1.1.0 — Unreleased

### Critical

1. **SQL injection in the public form** — raw `$_POST` values were concatenated into the `INSERT`, so any visitor could read or alter the whole database → inserts now use `$wpdb->insert()` with explicit `%s` formats (prepared statement), and every field is unslashed and sanitised first; non-string input (e.g. `name[]=`) is rejected.
2. **Client data export open to anyone** — `/?bloom_export=1` streamed every enquiry (names, emails, phones, funding status) with no login or permission check → export moved from `init` to an `admin_post_bloom_intake_export` handler (logged-in only, no `nopriv` hook), which requires `manage_options` and a valid nonce; the old URL no longer exports anything.
3. **Stored XSS in the admin enquiries list** — submitted values were echoed unescaped, so a visitor could plant a script that runs in an administrator's browser (site takeover) → every enquiry value in the list is escaped at output with `esc_html()`, so stored HTML/JS (including rows saved before #1) is shown as plain text; the export link uses `esc_url()` (#2) and the search box is fixed in #6.
4. **HubSpot private app token hard-coded in the plugin** — anyone with the code (or a repo/backup leak) gets CRM access, and rotating it needs a code deploy → token is read via `bloom_intake_hubspot_token()` from a `BLOOM_HUBSPOT_TOKEN` constant defined in `wp-config.php` (fed from the `HUBSPOT_ACCESS_TOKEN` environment variable; locally the git-ignored `.env`), the global variable is gone, and the leaked token must be revoked in HubSpot.

### High

5. **Any logged-in user could view all enquiries** — the admin page used the `read` capability, so even Subscribers could see clients' personal data → the menu page is registered with `manage_options` and the page callback re-checks it (defence in depth), so Subscribers/Editors get a 403; the export already requires it (#2).
6. **SQL injection and reflected XSS in the admin search** — the `s` parameter went straight into the SQL and back into the page → the term is unslashed and sanitised, the query uses `$wpdb->prepare()` with `$wpdb->esc_like()` (so `%` and `_` are matched literally), and the value is echoed back with `esc_attr()`.
7. **HubSpot outage showed clients an error page and lost the follow-up** — `wp_die()` printed HubSpot's raw error body, a blocking request could hang for 30 s, and the team email was never sent → the enquiry is saved and emailed first, HubSpot sync runs in the background via WP-Cron with retries, and the client always sees the thank-you message.
8. **Team stopped receiving new-enquiry emails after the SMTP plugin was installed** — the plugin called PHP `mail()` directly, which bypasses SMTP plugins → notifications are sent with `wp_mail()` and the recipient is filterable.
9. **No CSRF protection or server-side validation** — forged or junk submissions were accepted; consent was never checked; dropdowns accepted any value → nonce check, required fields, email/phone/postcode validation, consent required, dropdowns validated against an allow-list, errors shown inline with the visitor's input kept.
10. **Reflected XSS in the success message, and personal data in the URL** — the visitor's name from `?name=` was echoed unescaped and leaked into logs/analytics → the redirect carries only `?bloom_sent=1` and the message is static, escaped text.

### Medium

11. **Form rendered above the page heading** (client complaint) — the shortcode `echo`ed its HTML instead of returning it, so it printed before the theme output → the shortcode now returns its markup via output buffering.
12. **Phone numbers stored wrongly** (client complaint) — the `phone` column was `int(11)`: leading zeros were dropped (`0412345678` → `412345678`), spaces truncated it (`0412 345 678` → `412`), and `+61` numbers overflowed to `2147483647` → column changed to `varchar(20)`, numbers validated and normalised to `+61` format; existing corrupted rows are flagged rather than guessed.
13. **Site slow on every page** (client complaint) — `dbDelta()` ran on every request (`init`), and the assets loaded on every page → the table is created/upgraded only on activation or when the stored DB version changes.
14. **Outdated jQuery from a CDN and a missing script on every page** (client complaint) — jQuery 1.12.4 (known XSS issues) loaded render-blocking from a third party, duplicating WordPress's own jQuery, and `bloom-intake.js` returned 404 → CDN jQuery removed; CSS and a small vanilla-JS file are enqueued only when the shortcode is on the page, the script with `defer`.
15. **Broken redirect after submitting** — it appended `?sent=1` to `HTTP_REFERER` (breaks with existing query strings or no referer) and used the reserved WordPress `name` query var, so a successful submission landed on a 404 → `wp_safe_redirect()` to the validated referer with `add_query_arg()`.
16. **Returning clients failed to sync to HubSpot** — the plugin only *created* contacts, so an existing email returned 409; network errors (`WP_Error`) were not handled; the full name went into `firstname` → contacts are upserted by email, the name is split into first/last name, and errors are logged.
17. **Form and export handlers ran on every request** — both hooked into `init` for every page load → submissions handled on `template_redirect` only for our POST (the export moved to `admin-post.php` in #2).
18. **CSV export unsafe and incomplete** — no header row, and values starting with `=`, `+`, `-`, `@` could run as formulas in Excel (CSV injection) → header row added, such values are escaped.
19. **Admin list loaded every row at once** — no pagination, so the page slows down as enquiries grow → paginated list.

### Low

20. **Generic, unprefixed function names and a global token variable** (`create_table`, `handle_form`, `$hubspot_token`) — risk of fatal clashes with other plugins or themes → everything prefixed `bloom_intake_`, no globals.
21. **File could be loaded directly** — no `ABSPATH` guard → added.
22. **Incomplete plugin header** — no `Requires PHP`, `Requires at least`, `Text Domain`, or `License` → added (PHP 8.1+).
23. **Not translatable** — hard-coded English strings → all strings wrapped in translation functions with the `bloom-intake` text domain.
24. **No uninstall cleanup** — the table and options were left behind → `uninstall.php` removes them.
25. **Form not accessible** — labels not linked to fields, unlabelled consent checkbox, no `required`, wrong input types; this matters for Bloom's older visitors and screen-reader users → `for`/`id` pairs, `type="email"` / `type="tel"`, `autocomplete`, `required`, labelled consent, errors announced with `role="alert"`.
26. **Dropdown options had no `value` attributes** — submitted values depended on visible text → explicit values matching the server allow-list.
27. **No spam protection** — bots could fill the table and HubSpot → honeypot field.
28. **Enquiry dates in the database server's timezone** — `created_at` used MySQL `CURRENT_TIMESTAMP`, not the site timezone (Australia/Sydney) → stored with `current_time( 'mysql' )`.
29. **`json_encode()` instead of `wp_json_encode()`** → switched, for WordPress-consistent encoding and error handling.

### Added

30. **Funding type shown only when Funding status is "Approved"** — hidden and disabled client-side otherwise (works without JS: the field stays visible), and enforced on the server so `funding_type` is only saved when the status is Approved.
