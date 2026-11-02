<?php

/*
|--------------------------------------------------------------------------
| AI Providers (Milestone 2)
|--------------------------------------------------------------------------
|
| Default provider + model, per-worker overrides, and the explicit fallback
| map. Fallback fires ONLY when configured here AND the replacement
| supports the requested capability. Non-idempotent / externally visible
| actions are never auto-retried after a provider timeout — see
| AiProviderManager::attempt().
|
*/

return [

    'default_provider' => env('AI_DEFAULT_PROVIDER', 'groq'),

    'default_model' => env('AI_DEFAULT_MODEL', 'qwen/qwen3.8-27b'),

    'models' => [
        'text' => env('AI_TEXT_MODEL', 'qwen/qwen3.8-27b'),
    ],

    'text_max_tokens' => (int) env('AI_TEXT_MAX_TOKENS', 16384),
    'text_temperature' => (float) env('AI_TEXT_TEMPERATURE', 0.6),

    // Per-worker overrides: ['provider' => ..., 'model' => ...].
    'workers' => [
        // 'content-worker' => ['provider' => 'openai', 'model' => 'gpt-4o-mini'],
    ],

    // Explicit fallback map: worker type (or '*' wildcard) => provider name.
    // Empty by default: no silent cross-provider failover until configured.
    'fallback' => [
        'social-extraction-worker' => 'google',
    ],

    'timeout_seconds' => (int) env('AI_PROVIDER_TIMEOUT', 30),

    'max_attempts' => (int) env('AI_PROVIDER_MAX_ATTEMPTS', 3),

    'retry_backoff_ms' => (int) env('AI_PROVIDER_RETRY_BACKOFF_MS', 200),

    // Bounded LLM tool-calling loop (AiToolLoopService). Hard caps are
    // enforced in code regardless of config: steps <= 10, tokens/call <= 4000.
    'tool_loop' => [
        'max_steps' => (int) env('AI_TOOL_LOOP_MAX_STEPS', 5),
        'max_tokens_per_call' => (int) env('AI_TOOL_LOOP_MAX_TOKENS', 800),
        'token_budget' => (int) env('AI_TOOL_LOOP_TOKEN_BUDGET', 8000),
        'max_result_chars' => (int) env('AI_TOOL_LOOP_MAX_RESULT_CHARS', 4000),
    ],

];
