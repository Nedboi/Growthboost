<?php

namespace App\Services\AI\Providers;

use App\Contracts\AI\AiProviderRequest;
use App\Contracts\AI\AiProviderResponse;
use App\Contracts\AI\AIProviderInterface;

/**
 * Deterministic fake provider (Milestone 2).
 *
 * powers the mocked test suite: no network, no keys, canned content with
 * realistic token counts. Also the safe default when no provider key is
 * configured. Registered in the container as 'fake'.
 */
class FakeAiProvider implements AIProviderInterface
{
    public function __construct(
        protected string $content = 'Fake AI response for testing.',
        protected string $model = 'fake-test-model',
    ) {}

    public static function canned(string $content = 'Fake AI response for testing.'): self
    {
        return new self($content);
    }

    public function name(): string
    {
        return 'fake';
    }

    public function supports(string $capability): bool
    {
        return in_array($capability, ['text', 'tool_calling', 'structured_output', 'streaming'], true);
    }

    public function complete(AiProviderRequest $request): AiProviderResponse
    {
        return new AiProviderResponse(
            content: $this->content,
            promptTokens: 10,
            completionTokens: 8,
            totalTokens: 18,
            provider: $this->name(),
            model: $request->model ?: $this->model,
            messages: [['role' => 'assistant', 'content' => $this->content]],
            finishReason: 'stop',
        );
    }

    public function completeWithTools(AiProviderRequest $request, array $toolSchemas): AiProviderResponse
    {
        $base = $this->complete($request);

        return new AiProviderResponse(
            content: $base->content,
            promptTokens: $base->promptTokens,
            completionTokens: $base->completionTokens,
            totalTokens: $base->totalTokens,
            provider: $base->provider,
            model: $base->model,
            messages: $base->messages,
            toolCalls: [],
            finishReason: 'stop',
        );
    }

    public function completeStructured(AiProviderRequest $request, array $jsonSchema): AiProviderResponse
    {
        $base = $this->complete($request);
        $structured = [];
        foreach ($jsonSchema['properties'] ?? [] as $key => $def) {
            $structured[$key] = $def['default'] ?? null;
        }

        return new AiProviderResponse(
            content: $base->content,
            promptTokens: $base->promptTokens,
            completionTokens: $base->completionTokens,
            totalTokens: $base->totalTokens,
            provider: $base->provider,
            model: $base->model,
            messages: $base->messages,
            structured: $structured,
            finishReason: 'stop',
        );
    }

    public function stream(AiProviderRequest $request): iterable
    {
        $base = $this->complete($request);

        yield new AiProviderResponse(
            content: $base->content,
            promptTokens: $base->promptTokens,
            completionTokens: $base->completionTokens,
            totalTokens: $base->totalTokens,
            provider: $base->provider,
            model: $base->model,
            isStreamChunk: true,
            finishReason: 'stop',
        );
    }
}
