<?php

namespace App\Contracts\AI;

/**
 * Provider-agnostic completion response (Milestone 2).
 *
 * Adapters normalize vendor payloads into this shape. Business workers
 * and the orchestrator consume ONLY this object — never vendor JSON.
 */
class AiProviderResponse
{
    /**
     * @param  array<int, array{role: string, content: string}>  $messages
     * @param  array<int, array<string, mixed>>  $toolCalls  Normalized: [['id'=>, 'name'=>, 'arguments'=>[]], ...].
     * @param  array<string, mixed>|null  $structured  Decoded payload when completeStructured() was used.
     * @param  array<string, mixed>  $raw  Minimal vendor metadata (ids, not secrets).
     */
    public function __construct(
        public readonly string $content = '',
        public readonly int $promptTokens = 0,
        public readonly int $completionTokens = 0,
        public readonly int $totalTokens = 0,
        public readonly string $provider = '',
        public readonly string $model = '',
        public readonly array $messages = [],
        public readonly array $toolCalls = [],
        public readonly ?array $structured = null,
        public readonly bool $isStreamChunk = false,
        public readonly bool $isFallback = false,
        public readonly ?string $finishReason = null,
        public readonly array $raw = [],
    ) {}

    public function ok(): bool
    {
        return true;
    }

    /** Back-compat envelope consumed by legacy worker call sites (M2 migration). */
    public function toLegacyResult(): array
    {
        return [
            'status' => 'success',
            'content' => $this->content,
            'tokens_used' => $this->totalTokens,
            'provider' => $this->provider,
            'model' => $this->model,
        ];
    }

    public static function empty(string $provider, string $model, ?string $finishReason = null): self
    {
        return new self(provider: $provider, model: $model, finishReason: $finishReason);
    }

    public function withFallback(): self
    {
        return new self(
            content: $this->content,
            promptTokens: $this->promptTokens,
            completionTokens: $this->completionTokens,
            totalTokens: $this->totalTokens,
            provider: $this->provider,
            model: $this->model,
            messages: $this->messages,
            toolCalls: $this->toolCalls,
            structured: $this->structured,
            isStreamChunk: $this->isStreamChunk,
            isFallback: true,
            finishReason: $this->finishReason,
            raw: $this->raw,
        );
    }
}
