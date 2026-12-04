# Bloom Home Services: Senior Web Engineer task

| Part | Folder | Start with |
|---|---|---|
| 1. WordPress plugin, fixed and improved | [`bloom-intake/`](bloom-intake/) | [CHANGELOG](bloom-intake/CHANGELOG.md), [README](bloom-intake/README.md) |
| 2. AI agent for website visitors | [`ai-agent/`](ai-agent/) | [Test results](ai-agent/test_results.md), [README](ai-agent/README.md) |
| 3. Survey follow-up script | [`survey-task/`](survey-task/) | [Outputs](survey-task/output/), [README](survey-task/README.md) |
| 4. Theme and Get Started page | [`bloom-theme/`](bloom-theme/) | [SEO-AEO notes](bloom-theme/SEO-AEO.md), [mobile screenshot](bloom-theme/docs/mobile-full-page.jpg), [README](bloom-theme/README.md) |

**Live demo of parts 1 and 4:** <https://bloom-live.wowstudio.dev/>. Please use made-up details in the form. HubSpot
is switched off there on purpose, so visitors can't add contacts to the CRM.

How I used AI: [AI.md](AI.md)

**Hours spent:** 8.5 in total: 7.5 on the four parts, and 1 on putting a demo site live.

## Run it

### The website (parts 1 and 4)

You need Docker. From the repo root:

```bash
sh dev/setup.sh
```

This installs WordPress, turns on the plugin and theme, creates the page and prints an admin password.

- **Page:** <http://localhost:8090/get-started/>
- **Admin:** <http://localhost:8090/wp-admin/> (enquiries are under **Enquiries**)
- **Emails:** <http://localhost:8035>

### The survey script (part 3)

You need Python 3.9 or newer. It's a dry run by default and sends nothing.

```bash
python3 survey-task/survey_followup.py
```

### The AI agent (part 2)

It needs a model API key; a free Groq key works.

```bash
cp -n .env.example .env
```

Add your key to `.env` as `LLM_API_KEY`, then:

```bash
cd ai-agent && python3 -m venv .venv && .venv/bin/pip install -r requirements.txt && .venv/bin/python agent.py
```

### HubSpot (optional)

Add `HUBSPOT_ACCESS_TOKEN` to `.env` to send contacts to a HubSpot test account. Then run
`docker compose up -d` so the website picks it up. Without it, the website still saves and emails
enquiries, and the agent only prints its call backs.

## Decisions that affect more than one part

Each part's README lists its own assumptions. These are shared:

- **Bloom's street address is made up,** because the test pack doesn't include one.
- **No invented facts.** Services, areas, hours and funding details come from `ai-agent/knowledge.md`.
- **The plugin's original code is kept as comments** beside each fix, so the before and after can be
  compared. The numbers match the changelog.
- **Secrets stay out of the repo.** They're read from environment variables or the git-ignored `.env`.
- **The HubSpot token that came hard-coded in the original plugin should be revoked.** It's still in
  the first commit, because that commit is the plugin exactly as supplied.

## With more time

- **Plugin:** automated tests.
- **Agent:** repeat each test question many times, because answers vary between runs.
- **Page:** real photos of Bloom's team, and a test of the headline and form with real visitors.
