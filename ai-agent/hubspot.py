"""Create or update a HubSpot contact for a call-back request.

Call backs collect name, phone and best time to call (no email - Bloom's privacy note says it
only collects what it needs to contact you). HubSpot can only "upsert" on a unique property like
email, so the contact is matched by phone instead: search phone / mobilephone, then update the
match or create a new contact.

The token comes from the HUBSPOT_ACCESS_TOKEN environment variable (never from code).
"""

from __future__ import annotations

import os
import re
from dataclasses import dataclass

import httpx2

API = "https://api.hubapi.com/crm/v3/objects/contacts"


class CallbackError(Exception):
    """A problem the visitor can fix (e.g. an invalid phone number)."""


@dataclass
class CallbackResult:
    status: str  # created | updated | mocked
    contact_id: str
    phone: str


def normalise_phone(raw: str) -> str:
    """Australian mobile or landline -> +61XXXXXXXXX, or raise CallbackError."""
    compact = re.sub(r"[\s().\-]", "", raw)
    match = re.fullmatch(r"(?:\+?61|0)([2-478]\d{8})", compact)
    if not match:
        raise CallbackError("That doesn't look like an Australian phone number (for example 0412 345 678).")
    return "+61" + match.group(1)


def split_name(full_name: str) -> tuple[str, str]:
    parts = full_name.split()
    return (" ".join(parts[:-1]), parts[-1]) if len(parts) > 1 else (full_name.strip(), "")


def validate(name: str, phone: str, best_time: str) -> tuple[str, str, str]:
    name, best_time = " ".join(name.split()), " ".join(best_time.split())
    if not name or len(name) > 100:
        raise CallbackError("Please give a name (up to 100 characters).")
    if not best_time or len(best_time) > 100:
        raise CallbackError("Please say the best time to call (for example mornings or afternoons).")
    return name, normalise_phone(phone), best_time


class HubSpotClient:
    def __init__(self, token: str | None = None, timeout: float = 15.0) -> None:
        self.token = token or os.environ.get("HUBSPOT_ACCESS_TOKEN", "")
        if not self.token:
            raise RuntimeError("HUBSPOT_ACCESS_TOKEN is not set.")
        self.http = httpx2.Client(
            headers={"Authorization": f"Bearer {self.token}", "Content-Type": "application/json"},
            timeout=timeout,
        )

    def _check(self, response: httpx2.Response) -> dict:
        if response.status_code >= 400:
            # HubSpot's message only (never the request, which holds personal details).
            message = response.json().get("message", "") if response.content else ""
            raise RuntimeError(f"HubSpot HTTP {response.status_code}: {message[:200]}")
        return response.json()

    def find_by_phone(self, phone: str) -> str | None:
        body = {
            "filterGroups": [
                {"filters": [{"propertyName": "phone", "operator": "EQ", "value": phone}]},
                {"filters": [{"propertyName": "mobilephone", "operator": "EQ", "value": phone}]},
            ],
            "properties": ["phone"],
            "sorts": [{"propertyName": "lastmodifieddate", "direction": "DESCENDING"}],
            "limit": 1,
        }
        results = self._check(self.http.post(f"{API}/search", json=body)).get("results", [])
        return results[0]["id"] if results else None

    def request_callback(self, name: str, phone: str, best_time: str) -> CallbackResult:
        name, phone, best_time = validate(name, phone, best_time)
        first, last = split_name(name)
        message = f"Website call back request from {name}. Best time to call: {best_time}."
        contact_id = self.find_by_phone(phone)
        if contact_id:
            # Chat visitors aren't verified, so never rename an existing contact: only add the request.
            self._check(self.http.patch(f"{API}/{contact_id}", json={"properties": {"message": message}}))
            return CallbackResult("updated", contact_id, phone)
        properties = {"firstname": first, "lastname": last, "phone": phone, "message": message}
        created = self._check(self.http.post(API, json={"properties": properties}))
        return CallbackResult("created", created["id"], phone)


class MockHubSpot:
    """Used with --mock-hubspot or when no token is set: validates and prints, sends nothing."""

    def request_callback(self, name: str, phone: str, best_time: str) -> CallbackResult:
        name, phone, best_time = validate(name, phone, best_time)
        print(f"  [mock HubSpot] would create/update contact: {name}, {phone}, best time: {best_time}")
        return CallbackResult("mocked", "mock", phone)
