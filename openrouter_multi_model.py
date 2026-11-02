"""
OpenRouter Multi-Model Chat Client with Reasoning Support
"""
import os
import json
import time
import requests
from typing import List, Dict, Optional, Any, Tuple
from dataclasses import dataclass, asdict

BASE_URL = "https://openrouter.ai/api/v1/chat/completions"
MODELS_URL = "https://openrouter.ai/api/v1/models"

FREE_MODELS = [
    "cohere/north-mini-code:free",
    "dots-studio/dots-3-note-preview:free",
    "google/gemma-4-26b-a4b-it:free",
    "google/gemma-4-31b-it:free",
    "liquid/lfm-2.5-2.6b:free",
    "nvidia/nemotron-3-nano-omni-30b-a3b-reasoning:free",
    "nvidia/nemotron-3-ultra-550b-a55b:free",
    "nvidia/nemotron-3.5-content-safety:free",
    "nvidia/nemotron-3.5-lightning:free",
    "nvidia/nemotron-3.5-super-vl:free",
    "openrouter/free",
    "poolside/laguna-s-2.1:free",
    "poolside/laguna-xs-2.1:free",
    "recursive/flint-v1.0:free",
    "thinkingmachines/inkling-small:free",
    "thinkingmachines/inkling:free",
    "xingchen-agi/xing4.0-29b-a4b:free",
]

REASONING_SUPPORTED_MODELS = [
    "xingchen-agi/xing4.0-29b-a4b:free",
    "nvidia/nemotron-3-nano-omni-30b-a3b-reasoning:free",
    "recursive/flint-v1.0:free",
    "thinkingmachines/inkling:free",
    "thinkingmachines/inkling-small:free",
]

DEFAULT_MODEL = "xingchen-agi/xing4.0-29b-a4b:free"
REQUEST_TIMEOUT = 120
MAX_RETRIES = 3
RETRY_DELAY = 2


@dataclass
class ChatResponse:
    content: str
    model: str
    reasoning: Optional[str] = None
    reasoning_details: Optional[List[Dict]] = None
    finish_reason: Optional[str] = None
    usage: Optional[Dict[str, Any]] = None
    raw_response: Optional[Dict[str, Any]] = None


@dataclass
class ModelInfo:
    id: str
    name: str
    context_length: Optional[int]
    provider: str
    supports_reasoning: bool


class OpenRouterClient:
    def __init__(self, api_key: Optional[str] = None):
        self.api_key = api_key or os.getenv("OPENROUTER_API_KEY")
        if not self.api_key:
            raise ValueError(
                "OPENROUTER_API_KEY not set. "
                "Set it via environment variable or pass directly."
            )
        self.session = requests.Session()
        self.session.headers.update({
            "Authorization": f"Bearer {self.api_key}",
            "Content-Type": "application/json",
            "HTTP-Referer": "https://github.com/your-repo/growthboost",
            "X-Title": "GrowthBoost OpenRouter Client",
        })

    def get_available_models(self) -> List[ModelInfo]:
        try:
            resp = self.session.get(MODELS_URL, timeout=30)
            resp.raise_for_status()
            data = resp.json()
            models = []
            for m in data.get("data", []):
                pricing = m.get("pricing", {})
                is_free = (
                    str(pricing.get("prompt", "0")) == "0"
                    and str(pricing.get("completion", "0")) == "0"
                )
                if not is_free:
                    continue
                models.append(ModelInfo(
                    id=m.get("id", ""),
                    name=m.get("name", ""),
                    context_length=m.get("context_length"),
                    provider=m.get("provider", {}).get("name", "unknown"),
                    supports_reasoning=m.get("id", "") in REASONING_SUPPORTED_MODELS,
                ))
            return models
        except Exception as e:
            print(f"Warning: Could not fetch models from API: {e}")
            return [
                ModelInfo(
                    id=mid,
                    name=mid.split("/")[-1] if "/" in mid else mid,
                    context_length=None,
                    provider="unknown",
                    supports_reasoning=mid in REASONING_SUPPORTED_MODELS,
                )
                for mid in FREE_MODELS
            ]

    def _build_payload(
        self,
        model: str,
        messages: List[Dict[str, str]],
        reasoning_enabled: bool = False,
        reasoning_effort: Optional[str] = None,
        reasoning_max_tokens: Optional[int] = None,
        temperature: float = 0.7,
        max_tokens: Optional[int] = None,
        top_p: Optional[float] = None,
        **kwargs
    ) -> Dict[str, Any]:
        payload: Dict[str, Any] = {
            "model": model,
            "messages": messages,
            "temperature": temperature,
        }
        if max_tokens:
            payload["max_tokens"] = max_tokens
        if top_p is not None:
            payload["top_p"] = top_p
        if reasoning_enabled:
            reasoning_config: Dict[str, Any] = {"enabled": True}
            if reasoning_effort:
                reasoning_config["effort"] = reasoning_effort
            if reasoning_max_tokens:
                reasoning_config["max_tokens"] = reasoning_max_tokens
            payload["reasoning"] = reasoning_config
        for key, value in kwargs.items():
            if value is not None:
                payload[key] = value
        return payload

    def _extract_response(self, data: Dict[str, Any]) -> ChatResponse:
        choice = data["choices"][0]
        message = choice.get("message", {})
        return ChatResponse(
            content=message.get("content", "") or "",
            model=data.get("model", ""),
            reasoning=message.get("reasoning"),
            reasoning_details=message.get("reasoning_details"),
            finish_reason=choice.get("finish_reason"),
            usage=data.get("usage"),
            raw_response=data,
        )

    def chat(
        self,
        messages: List[Dict[str, str]],
        model: str = DEFAULT_MODEL,
        reasoning_enabled: bool = False,
        reasoning_effort: Optional[str] = None,
        reasoning_max_tokens: Optional[int] = None,
        temperature: float = 0.7,
        max_tokens: Optional[int] = None,
        top_p: Optional[float] = None,
        preserve_reasoning: bool = True,
        **kwargs
    ) -> ChatResponse:
        cleaned_messages = []
        for msg in messages:
            cleaned = {"role": msg["role"], "content": msg.get("content", "")}
            if "reasoning_details" in msg and msg["reasoning_details"] is not None:
                cleaned["reasoning_details"] = msg["reasoning_details"]
            cleaned_messages.append(cleaned)

        payload = self._build_payload(
            model=model,
            messages=cleaned_messages,
            reasoning_enabled=reasoning_enabled,
            reasoning_effort=reasoning_effort,
            reasoning_max_tokens=reasoning_max_tokens,
            temperature=temperature,
            max_tokens=max_tokens,
            top_p=top_p,
            **kwargs,
        )

        last_error = None
        for attempt in range(MAX_RETRIES):
            try:
                resp = self.session.post(
                    BASE_URL,
                    json=payload,
                    timeout=REQUEST_TIMEOUT,
                )
                resp.raise_for_status()
                data = resp.json()
                return self._extract_response(data)

            except requests.exceptions.HTTPError as e:
                last_error = e
                status = e.response.status_code if e.response else 0
                body = e.response.text if e.response else ""
                if 400 <= status < 500 and status != 429:
                    print(f"Client error {status}: {body}")
                    break
                if attempt < MAX_RETRIES - 1:
                    print(f"Attempt {attempt + 1} failed (HTTP {status}), retrying in {RETRY_DELAY}s...")
                    time.sleep(RETRY_DELAY * (attempt + 1))
                else:
                    print(f"All retries failed. Last error: {body}")
                    raise

            except requests.exceptions.RequestException as e:
                last_error = e
                if attempt < MAX_RETRIES - 1:
                    print(f"Attempt {attempt + 1} failed ({e}), retrying in {RETRY_DELAY}s...")
                    time.sleep(RETRY_DELAY * (attempt + 1))
                else:
                    raise

        raise last_error

    def chat_with_reasoning_preservation(
        self,
        user_message: str,
        model: str = DEFAULT_MODEL,
        conversation_history: Optional[List[Dict[str, str]]] = None,
        reasoning_effort: Optional[str] = None,
        reasoning_max_tokens: Optional[int] = None,
        **kwargs
    ) -> Tuple[ChatResponse, List[Dict[str, str]]]:
        if conversation_history is None:
            messages = [{"role": "user", "content": user_message}]
        else:
            messages = list(conversation_history)
            messages.append({"role": "user", "content": user_message})

        supports_reasoning = model in REASONING_SUPPORTED_MODELS

        response = self.chat(
            messages=messages,
            model=model,
            reasoning_enabled=supports_reasoning,
            reasoning_effort=reasoning_effort,
            reasoning_max_tokens=reasoning_max_tokens,
            **kwargs,
        )

        assistant_msg: Dict[str, str] = {
            "role": "assistant",
            "content": response.content,
        }

        if response.reasoning_details is not None:
            assistant_msg["reasoning_details"] = response.reasoning_details

        updated_history = messages + [assistant_msg]

        return response, updated_history

    def test_model(self, model: str, prompt: str = "How many r's are in 'strawberry'?") -> Dict[str, Any]:
        print(f"\n{'=' * 60}")
        print(f"Testing model: {model}")
        print(f"{'=' * 60}")
        try:
            response, history = self.chat_with_reasoning_preservation(
                user_message=prompt,
                model=model,
            )
            result = {
                "model": model,
                "success": True,
                "content": response.content,
                "reasoning": response.reasoning,
                "has_reasoning_details": response.reasoning_details is not None,
                "reasoning_details_count": len(response.reasoning_details) if response.reasoning_details else 0,
                "finish_reason": response.finish_reason,
                "usage": response.usage,
            }
            print(f"Response: {response.content}")
            if response.reasoning:
                print(f"Reasoning: {response.reasoning[:200]}...")
            if response.reasoning_details:
                print(f"Reasoning details: {len(response.reasoning_details)} items")
            if response.usage:
                print(f"Usage: {json.dumps(response.usage, indent=2)}")
            return result
        except Exception as e:
            print(f"ERROR: {e}")
            return {
                "model": model,
                "success": False,
                "error": str(e),
            }

    def test_all_free_models(
        self,
        prompt: str = "How many r's are in the word 'strawberry'?",
        limit: Optional[int] = None,
    ) -> List[Dict[str, Any]]:
        models_to_test = FREE_MODELS[:limit] if limit else FREE_MODELS
        results = []
        print(f"\n{'#' * 70}")
        print(f"Testing {len(models_to_test)} free OpenRouter models")
        print(f"{'#' * 70}")
        for i, model in enumerate(models_to_test, 1):
            print(f"\n[{i}/{len(models_to_test)}] ", end="")
            result = self.test_model(model, prompt)
            results.append(result)
        print(f"\n{'#' * 70}")
        print("SUMMARY")
        print(f"{'#' * 70}")
        successful = [r for r in results if r.get("success")]
        failed = [r for r in results if not r.get("success")]
        print(f"Successful: {len(successful)}/{len(results)}")
        print(f"Failed: {len(failed)}/{len(results)}")
        if failed:
            print("\nFailed models:")
            for r in failed:
                print(f"  - {r['model']}: {r.get('error', 'Unknown error')}")
        return results


def main():
    api_key = os.getenv("OPENROUTER_API_KEY")
    if not api_key:
        print("ERROR: OPENROUTER_API_KEY environment variable not set.")
        print("\nGet your key at: https://openrouter.ai/settings/keys")
        print("Then run:  export OPENROUTER_API_KEY='sk-or-v1-your-key'")
        print("Or on Windows PowerShell:  $env:OPENROUTER_API_KEY='sk-or-v1-your-key'")
        return

    client = OpenRouterClient(api_key)

    # Example 1: Single model test with reasoning preservation
    print("\n" + "=" * 70)
    print("EXAMPLE 1: Single model with reasoning preservation")
    print("=" * 70)

    prompt = "How many r's are in the word 'strawberry'?"

    response, history = client.chat_with_reasoning_preservation(
        user_message=prompt,
        model=DEFAULT_MODEL,
    )

    print(f"\nFirst response: {response.content}")
    print(f"Reasoning details preserved: {response.reasoning_details is not None}")

    # Second turn - continue conversation with preserved reasoning
    response2, history2 = client.chat_with_reasoning_preservation(
        user_message="Are you sure? Think carefully.",
        model=DEFAULT_MODEL,
        conversation_history=history,
    )

    print(f"\nSecond response: {response2.content}")
    print(f"Usage: {response2.usage}")

    # Example 2: Test all free models
    print("\n" + "=" * 70)
    print("EXAMPLE 2: Test all free models")
    print("=" * 70)

    results = client.test_all_free_models(limit=5)

    # Example 3: List available models
    print("\n" + "=" * 70)
    print("AVAILABLE FREE MODELS")
    print("=" * 70)

    models = client.get_available_models()
    for m in models:
        reasoning_tag = " [REASONING]" if m.supports_reasoning else ""
        print(f"  {m.id}{reasoning_tag}")


if __name__ == "__main__":
    main()
