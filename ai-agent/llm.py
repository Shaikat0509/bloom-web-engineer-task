"""Minimal client for any OpenAI-compatible chat API (Groq by default; also Ollama, Gemini, ...).

Settings come from environment variables, so changing provider needs no code change:
  LLM_API_KEY   the provider's API key
  LLM_BASE_URL  default https://api.groq.com/openai/v1   (Ollama: http://localhost:11434/v1)
  LLM_MODEL     default openai/gpt-oss-120b
"""

from __future__ import annotations

import os
import time

import httpx2

DEFAULT_BASE_URL = "https://api.groq.com/openai/v1"
DEFAULT_MODEL = "openai/gpt-oss-120b"


class LLMError(Exception):
    """The model could not be reached or gave no usable answer."""


class ChatClient:
    def __init__(self) -> None:
        self.model = os.environ.get("LLM_MODEL") or DEFAULT_MODEL
        self.url = (os.environ.get("LLM_BASE_URL") or DEFAULT_BASE_URL).rstrip("/") + "/chat/completions"
        self.http = httpx2.Client(timeout=60, headers={"Authorization": f"Bearer {os.environ.get('LLM_API_KEY', '')}"})

    def complete(self, messages: list[dict], tools: list[dict]) -> dict:
        """Return the assistant message. Waits and retries on rate limits (429) and server errors."""
        body = {"model": self.model, "messages": messages, "temperature": 0, "max_completion_tokens": 1500}
        if tools:
            body["tools"] = tools
        problem = ""
        for attempt in range(4):
            try:
                response = self.http.post(self.url, json=body)
            except httpx2.HTTPError as error:
                problem = type(error).__name__
                time.sleep(2 ** attempt)
                continue
            if response.status_code == 200:
                return response.json()["choices"][0]["message"]
            problem = f"HTTP {response.status_code}"
            if response.status_code != 429 and response.status_code < 500:
                break  # Bad key, bad request: retrying can't help.
            try:
                wait = float(response.headers.get("retry-after", 2 ** attempt))
            except ValueError:
                wait = 2 ** attempt
            if wait > 60:
                break  # A daily limit, not a per-minute one.
            time.sleep(wait)
        raise LLMError(problem)
