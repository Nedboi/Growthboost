<?php

namespace App\Services\AI\Providers;

use RuntimeException;

/**
 * Normalized provider failure (Milestone 2).
 *
 * Adapters throw this instead of leaking vendor SDK / HTTP exceptions.
 * $retryable marks transient errors (429 / 5xx / network) eligible for
 * bounded retry with backoff; everything else fails fast. $status carries
 * the vendor HTTP status when known (null for transport failures).
 */
class AiProviderException extends RuntimeException
{
    public function __construct(
        string $message,
        public readonly string $provider = '',
        public readonly bool $retryable = false,
        public readonly ?int $status = null,
        ?\Throwable $previous = null,
    ) {
        parent::__construct($message, 0, $previous);
    }

    public static function missingKey(string $provider): self
    {
        return new self("API key not configured for provider [{$provider}]", $provider, false, null);
    }

    public static function unsupported(string $provider, string $capability): self
    {
        return new self("Provider [{$provider}] does not support [{$capability}]", $provider, false, null);
    }

    /** Never include keys, tokens, or full prompts in messages — redacted at throw sites. */
    public function context(): array
    {
        return [
            'provider' => $this->provider,
            'retryable' => $this->retryable,
            'status' => $this->status,
        ];
    }
}
