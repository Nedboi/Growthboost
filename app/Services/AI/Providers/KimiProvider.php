<?php

namespace App\Services\AI\Providers;

/**
 * Kimi (Moonshot AI) adapter (Milestone 2).
 *
 * Kimi Chat API is OpenAI-compatible:
 *   Endpoint: https://api.moonshot.ai/v1/chat/completions
 *   Key:      config('services.kimi.key')  (env: MOONSHOT_API_KEY)
 *
 * Canonical name: 'kimi'. Default model: moonshot-v1-8k.
 */
class KimiProvider extends OpenAiCompatibleProvider
{
    public function name(): string
    {
        return 'kimi';
    }

    protected function baseUrl(): string
    {
        return 'https://api.moonshot.ai/v1';
    }

    protected function keyConfigPath(): string
    {
        return 'kimi';
    }
}
