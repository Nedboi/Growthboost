<?php

namespace App\Services\AI\Providers;

/**
 * DeepSeek adapter (Milestone 2).
 *
 * DeepSeek Chat API is OpenAI-compatible:
 *   Endpoint: https://api.deepseek.com/v1/chat/completions
 *   Key:      config('services.deepseek.key')  (env: DEEPSEEK_API_KEY)
 *
 * Canonical name: 'deepseek'. Default model: deepseek-chat.
 */
class DeepSeekProvider extends OpenAiCompatibleProvider
{
    public function name(): string
    {
        return 'deepseek';
    }

    protected function baseUrl(): string
    {
        return 'https://api.deepseek.com/v1';
    }

    protected function keyConfigPath(): string
    {
        return 'deepseek';
    }
}
