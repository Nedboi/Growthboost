<?php

namespace App\Services\AI\Providers;

/**
 * Qwen (Alibaba Tongyi Qianwen) adapter (Milestone 2).
 *
 * Qwen exposes an OpenAI-compatible compatible-mode endpoint:
 *   Endpoint: https://dashscope.aliyuncs.com/compatible-mode/v1/chat/completions
 *   Key:      config('services.qwen.key')  (env: QWEN_API_KEY)
 *
 * Canonical name: 'qwen'. Default model: qwen-turbo.
 */
class QwenProvider extends OpenAiCompatibleProvider
{
    public function name(): string
    {
        return 'qwen';
    }

    protected function baseUrl(): string
    {
        return 'https://dashscope.aliyuncs.com/compatible-mode/v1';
    }

    protected function keyConfigPath(): string
    {
        return 'qwen';
    }
}
