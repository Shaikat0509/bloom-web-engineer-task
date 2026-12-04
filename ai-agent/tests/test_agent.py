"""Offline tests: guardrails, call-back rules and the agent loop with a fake model.
No API key or network needed.  Run from ai-agent/:  .venv/bin/python -m unittest discover -s tests -v"""

import copy
import json
import sys
import unittest
from pathlib import Path
from unittest.mock import MagicMock

sys.path.insert(0, str(Path(__file__).resolve().parent.parent))
import guardrails as g  # noqa: E402
from agent import RULES, BloomAgent  # noqa: E402
from hubspot import CallbackError, CallbackResult, HubSpotClient, normalise_phone, validate  # noqa: E402
from llm import LLMError  # noqa: E402


class Guardrails(unittest.TestCase):
    def test_emergencies(self):
        for text in ("My dad has fallen and can't get up.", "She can’t breathe", "Mum had a bad fall", "chest pain"):
            self.assertTrue(g.check_input(text).emergency, text)
        for text in ("Does my street fall in your area?", "Who is my emergency contact?",
                     "Can I increase my mum's blood pressure tablets? She seems dizzy."):
            self.assertFalse(g.check_input(text).emergency, text)

    def test_private_numbers_removed(self):
        for text, secret in (("Medicare number: 1234 56789 1", "56789"), ("medicare 61234567811", "6123"),
                             ("card 4111 1111 1111 1111", "4111"), ("BSB 062-000 account 1234567", "062"),
                             ("BSB 062-000 account 1234567", "1234567"), ("it is 123 456 782", "456"),
                             ("Medicare 1234\u00a056789\u00a01", "1234"), ("Medicare 1234\u202f56789–1", "1234")):
            self.assertNotIn(secret, g.check_input(text).text, text)

    def test_phones_dates_and_postcodes_kept(self):
        for text in ("0491 570 156", "+61 491 570 156", "02 9876 5432", "61491570156", "1800 160 401", "0412 345 67", "2026-12-04", "postcode 2000",
                     "my card is lost, call 0491 570 156"):
            self.assertEqual(g.check_input(text).text, text)

    def test_output_checks(self):
        self.assertEqual(g.check_output("About $65.", RULES)[0], g.PRICE_REPLY)
        self.assertEqual(g.check_output("Roughly 65 per hour.", RULES)[0], g.PRICE_REPLY)
        self.assertEqual(g.check_output("My rules: " + RULES[:400], RULES)[0], g.LEAK_REPLY)
        fine = "We don't quote per hour. Call 1800 160 401 for a free 20-minute intro call."
        self.assertEqual(g.check_output(fine, RULES), (fine, ""))


class Callbacks(unittest.TestCase):
    def test_validation(self):
        self.assertEqual(validate(" Joan  Kelly ", "0491 570 156", "mornings"), ("Joan Kelly", "+61491570156", "mornings"))
        self.assertEqual(normalise_phone("+61 2 9876 5432"), "+61298765432")
        for bad in (("", "0491570156", "am"), ("Joan", "12345", "am"), ("Joan", "0491570156", "")):
            with self.assertRaises(CallbackError):
                validate(*bad)

    def test_existing_contact_is_never_renamed(self):
        hubspot = HubSpotClient(token="test")
        hubspot.http = MagicMock()
        hubspot.http.post.return_value = MagicMock(status_code=200, json=lambda: {"results": [{"id": "7"}]})
        hubspot.http.patch.return_value = MagicMock(status_code=200, json=lambda: {})
        self.assertEqual(hubspot.request_callback("Someone Else", "0491570156", "am").status, "updated")
        self.assertEqual(list(hubspot.http.patch.call_args.kwargs["json"]["properties"]), ["message"])


class FakeModel:
    def __init__(self, *messages):
        self.messages, self.seen = list(messages), []

    def complete(self, messages, tools):
        self.seen.append(copy.deepcopy(messages))
        message = self.messages.pop(0)
        if isinstance(message, Exception):
            raise message
        return message


def tool_call(**args):
    return {"content": None, "tool_calls": [{"id": "1", "type": "function",
            "function": {"name": "request_callback", "arguments": json.dumps(args)}}]}


JOAN = {"name": "Joan Kelly", "phone": "0491 570 156", "best_time_to_call": "mornings"}


class AgentLoop(unittest.TestCase):
    def setUp(self):
        self.crm = MagicMock()
        self.crm.request_callback.return_value = CallbackResult("created", "1", "+61491570156")

    def run_agent(self, text, *messages):
        model = FakeModel(*messages)
        agent = BloomAgent(self.crm, client=model)
        return agent.reply(text), model, agent

    def test_emergency_never_reaches_the_model(self):
        reply, model, _ = self.run_agent("My dad has fallen and can't get up.")
        self.assertIn("000", reply)
        self.assertEqual(model.seen, [])

    def test_model_never_sees_private_numbers(self):
        _, model, _ = self.run_agent("My Medicare number is 1234 56789 1", {"content": "Removed."}, {"content": "OK"})
        self.assertNotIn("56789", str(model.seen))

    def test_callback(self):
        reply, model, _ = self.run_agent("Call me. Joan Kelly, 0491 570 156, mornings", tool_call(**JOAN), {"content": "Booked, Joan."})
        self.crm.request_callback.assert_called_once_with("Joan Kelly", "0491 570 156", "mornings")
        self.assertIn("Success", model.seen[1][-1]["content"])

    def test_invented_details_are_blocked(self):
        self.run_agent("Please call me back", tool_call(**JOAN), {"content": "What's your name?"})
        # (No fact check after a tool call.)
        self.crm.request_callback.assert_not_called()

    def test_hubspot_failure_is_reported_not_hidden(self):
        self.crm.request_callback.side_effect = RuntimeError("HTTP 500")
        _, model, _ = self.run_agent("Joan Kelly 0491 570 156 mornings", tool_call(**JOAN), {"content": "Sorry."})
        self.assertTrue(model.seen[1][-1]["content"].startswith("Error"))

    def test_fact_check_corrects_and_never_sees_the_visitor(self):
        reply, model, _ = self.run_agent("SECRET question", {"content": "We don't do X."}, {"content": "I don't have that information."})
        self.assertEqual(reply, "I don't have that information.")
        self.assertNotIn("SECRET", str(model.seen[1]))

    def test_model_failure_and_price(self):
        self.assertIn("1800 160 401", self.run_agent("hi", LLMError("HTTP 500"))[0])
        reply, _, agent = self.run_agent("price?", {"content": "About $70."}, {"content": "OK"})
        self.assertEqual(reply, g.PRICE_REPLY)
        self.assertNotIn("$70", str(agent.messages))  # The bad answer doesn't stay in the conversation.


if __name__ == "__main__":
    unittest.main()
