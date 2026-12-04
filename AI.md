# How I used AI

## Tools

| Tool | Used for |
|---|---|
| **Claude Code** (Claude Opus 5.5) | Wrote most of the code, tests and documentation in all four parts, working step by step under my direction. |
| **`gpt-oss-120b`** on Groq | The model inside the visitor agent (part 2). |

## How I worked with it

- I set the order of the parts and had the plugin fixed one problem at a time. Each fix came with the
  before and after code and its test results before I moved on.
- I made the choices that were mine to make, such as the model, the photos and keeping the original
  plugin code visible beside each fix.
- I committed, pushed and merged the work myself, part by part.

## Where the AI got it wrong

**The Get Started page.** Claude's first version scored 100 on Lighthouse and met every requirement on
the list. It was still a weak page: plain text, a cartoon house, and the form far down. I rejected it
and asked for a page that would convince a visitor. The form now sits beside the headline, with real
photos. A perfect score hadn't measured whether the page would work.

**The visitor agent.** It said Bloom doesn't offer overnight care, which the knowledge base never says.
The automatic checks passed that answer, because they only looked for keywords. It showed up when the
replies were read in full. A second check now compares each reply with the knowledge base.

## How the output was checked

- **Plugin:** real form submissions, including forged and malicious ones, with the results checked in
  the database, the email inbox and a HubSpot test account.
- **Survey script:** 17 tests, plus totals recounted separately from the raw file.
- **Agent:** 13 offline tests and the 10 test questions, with every reply read and not just scored.
- **Page:** Lighthouse, and screenshots at phone and desktop sizes.
- **Setup:** run from a fresh copy of the repo.

Claude ran most of these checks and reported the results to me.

**What I checked myself:** TODO
