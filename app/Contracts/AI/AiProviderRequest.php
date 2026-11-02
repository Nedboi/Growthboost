<?php

namespace App\Contracts\AI;

/**
 * Provider-agnostic completion request (Milestone 2).
 *
 * Workers build this value object; adapters translate it into the
 * vendor-specific payload. No vendor field names leak past this point.
 */
class AiProviderRequest
{
    /**
     * @param  array<int, array{role: string, content: string}>  $messages
     * @param  array<int, array<string, mixed>>  $media  Optional multimodal parts: ['type' => 'image_url', 'url' => ...].
     */
    public function __construct(
        public readonly array $messages,
        public readonly string $model,
        public readonly int $maxTokens = 1000,
        public readonly float $temperature = 0.7,
        public readonly ?string $reasoningEffort = null,
        public readonly array $media = [],
        public readonly ?int $tenantId = null,
        public readonly ?string $featureType = null,
    ) {}

    public static function text(string $prompt, string $model, int $maxTokens = 1000, float $temperature = 0.7, ?string $reasoningEffort = null): self
    {
        return new self(
            messages: [['role' => 'user', 'content' => $prompt]],
            model: $model,
            maxTokens: $maxTokens,
            temperature: $temperature,
            reasoningEffort: $reasoningEffort,
        );
    }

    public function toArray(): array
    {
        $payload = [
            'model' => $this->model,
            'messages' => $this->messages,
            'max_completion_tokens' => $this->maxTokens,
            'max_tokens' => $this->maxTokens,
            'temperature' => $this->temperature,
        ];

        if ($this->reasoningEffort !== null) {
            $payload['reasoning_effort'] = $this->reasoningEffort;
        }

        return $payload;
    }
}
