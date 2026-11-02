<?php

namespace App\Services\AI\Providers;

/**
 * Google GenAI adapter (Milestone 2).
 *
 * Google exposes an OpenAI-compatible endpoint at the /v1beta/openai path:
 *   Endpoint: https://generativelanguage.googleapis.com/v1beta/openai
 *   Key:      config('services.google.key')  (env: GOOGLE_AI_KEY)
 *
 * Canonical name: 'google'. Default model: gemini-2.0-flash.
 */
class GoogleProvider extends OpenAiCompatibleProvider
{
    public function name(): string
    {
        return 'google';
    }

    protected function baseUrl(): string
    {
        return 'https://generativelanguage.googleapis.com/v1beta/openai';
    }

    protected function keyConfigPath(): string
    {
        return 'google';
    }
}
