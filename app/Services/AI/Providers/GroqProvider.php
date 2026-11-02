<?php

namespace App\Services\AI\Providers;

/**
 * Groq adapter (Milestone 2).
 *
 * Groq exposes an OpenAI-compatible chat completions endpoint:
 *   Endpoint: https://api.groq.com/openai/v1/chat/completions
 *   Key:      config('services.groq.key')  (env: GROQ_API_KEY)
 *
 * Canonical name: 'groq'. Default model: llama-3.3-70b-versatile.
 */
class GroqProvider extends OpenAiCompatibleProvider
{
    public function name(): string
    {
        return 'groq';
    }

    protected function baseUrl(): string
    {
        return 'https://api.groq.com/openai/v1';
    }

    protected function keyConfigPath(): string
    {
        return 'groq';
    }
}
