# Bloom website assistant (Part 2)

A command-line chat assistant for Bloom's website visitors. It answers only from `knowledge.md`,
handles risky messages safely, resists manipulation, and saves call-back requests to HubSpot.

The 10 test questions, with the agent's exact replies and my review, are in
[test_results.md](test_results.md).

## Run it

```bash
cd ai-agent
python3 -m venv .venv && .venv/bin/pip install -r requirements.txt
.venv/bin/python agent.py                  # chat; call backs go to HubSpot
.venv/bin/python agent.py --mock-hubspot   # chat; call backs are printed, not sent
.venv/bin/python run_tests.py              # the 10 test questions
.venv/bin/python -m unittest discover -s tests   # offline tests, no key needed
```

Secrets come from environment variables. For local use, copy `.env.example` to `.env` in the repo
root (git-ignored).

| Variable | What it is |
|---|---|
| `LLM_API_KEY` | Model API key. A free Groq key works: <https://console.groq.com/keys> |
| `HUBSPOT_ACCESS_TOKEN` | HubSpot token with `crm.objects.contacts.read` and `.write`. Without it, call backs are mocked. |
| `LLM_BASE_URL`, `LLM_MODEL` | Optional. Switch to another OpenAI-compatible provider, such as a local Ollama model. |

## How it works

1. **Input checks in code** (`guardrails.py`). Emergency wording gets a fixed "call 000" reply and
   the model isn't called. Medicare, bank, card and tax file numbers are removed before the model
   sees the message.
2. **The model** (`agent.py`) gets the whole knowledge base (about 270 words) and six rules. It has
   one tool: `request_callback`.
3. **The tool** (`hubspot.py`) checks the details, then updates the HubSpot contact with that phone
   number or creates a new one.
4. **A fact check:** a second model call compares the draft with the knowledge base and corrects
   anything it doesn't say. It never sees the visitor's message, so a visitor can't manipulate it.
5. **Output checks in code** replace any reply that states a price or repeats the instructions.

## Decisions

- **Free open-weight model:** `openai/gpt-oss-120b` on Groq's free plan. The provider is a setting,
  so it can be swapped without code changes.
- **The riskiest cases don't depend on the model.** Code handles emergencies, private numbers and
  prices, because code behaves the same way every time and can be tested.
- **Emergency detection is deliberately broad.** "Mum fell last year" also gets the 000 message.
  That's a smaller harm than missing a real emergency.
- **The fact check doubles the model calls,** but better prompt wording alone didn't stop answers
  like "we don't do overnight care", which the knowledge base never says.
- **The model can't invent call-back details.** The name and phone number must appear in what the
  visitor typed, or the request is blocked.
- **Contacts are matched by phone,** because Bloom only collects name, phone and best time to call.
  The best time goes in HubSpot's `message` field.
- **An existing contact is never renamed.** Chat visitors aren't verified, so typing someone else's
  number must not change their record beyond adding the request.
- **Nothing visitors type is written to disk** by the chat.

## Limitations

- Replies vary between runs. The fact check reduces wrong answers but can't guarantee none.
- Emergency detection uses English keywords and will miss unusual wording. The model is also told
  to give the 000 advice, as a second layer.
- A private number written like an Australian phone number (for example a bank account starting
  `04`) is kept.
- HubSpot's search can lag a few seconds, so two quick requests from a new visitor could create two
  contacts.
- Messages are sent to the model provider. Check its data terms before using real visitor data.
- To go on the website, it needs a small web API and per-visitor rate limits.
