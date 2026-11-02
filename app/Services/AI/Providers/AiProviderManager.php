<?php

namespace App\Services\AI\Providers;

use App\Contracts\AI\AiProviderRequest;
use App\Contracts\AI\AiProviderResponse;
use App\Contracts\AI\AIProviderInterface;
use App\Services\AI\Providers\DeepSeekProvider;
use App\Services\AI\Providers\GoogleProvider;
use App\Services\AI\Providers\GroqProvider;
use App\Services\AI\Providers\KimiProvider;
use App\Services\AI\Providers\QwenProvider;

/**
 * Provider manager (Milestone 2).
 *
 * Single entry point for workers/services to reach an AI provider:
 *  - explicit, controlled registry (no arbitrary class instantiation);
 *  - default provider/model from config/ai-providers.php, per-worker overrides;
 *  - bounded retry with backoff for TRANSIENT errors only (attempt());
 *  - explicit capability-checked fallback — only when configured;
 *  - provider error normalization via AiProviderException.
 *
 * attempt() is for LLM completions (idempotent generate/read). It must NOT
 * wrap non-idempotent or externally visible actions (publishing, checkout,
 * order creation) — those never auto-retry after a timeout.
 */
class AiProviderManager
{
    /** @var array<string, callable(): AIProviderInterface> */
    protected array $factories = [];

    /** @var array<string, AIProviderInterface> */
    protected array $resolved = [];

    protected array $config;

    public function __construct(?array $config = null)
    {
        $this->config = $config ?? (array) config('ai-providers', []);

        // Explicit registry: only these names are resolvable.
        $this->register('fake', fn () => new FakeAiProvider());
        $this->register('openai', fn () => new OpenAiProvider(
            timeoutSeconds: max(1, (int) ($this->config['timeout_seconds'] ?? 30)),
        ));

        $this->register('deepseek', fn () => new DeepSeekProvider(
            timeoutSeconds: max(1, (int) ($this->config['timeout_seconds'] ?? 30)),
        ));

        $this->register('qwen', fn () => new QwenProvider(
            timeoutSeconds: max(1, (int) ($this->config['timeout_seconds'] ?? 30)),
        ));

        $this->register('kimi', fn () => new KimiProvider(
            timeoutSeconds: max(1, (int) ($this->config['timeout_seconds'] ?? 30)),
        ));

        $this->register('groq', fn () => new GroqProvider(
            timeoutSeconds: max(1, (int) ($this->config['timeout_seconds'] ?? 30)),
        ));

        $this->register('google', fn () => new GoogleProvider(
            timeoutSeconds: max(1, (int) ($this->config['timeout_seconds'] ?? 30)),
        ));

        // Anthropic adapters intentionally NOT registered yet —
        // they arrive in a later milestone. Unknown names fail fast rather
        // than silently degrading (see provider()).
    }

    public function register(string $name, callable $factory): void
    {
        $this->factories[$name] = $factory;
        unset($this->resolved[$name]);
    }

    public function has(string $name): bool
    {
        return isset($this->factories[$name]);
    }

    /**
     * @throws AiProviderException when the name was never registered.
     */
    public function provider(string $name): AIProviderInterface
    {
        if (!isset($this->factories[$name])) {
            throw new AiProviderException("Unknown AI provider [{$name}]", $name, false, null);
        }

        return $this->resolved[$name] ??= ($this->factories[$name])();
    }

    public function defaultProvider(): AIProviderInterface
    {
        return $this->provider((string) ($this->config['default_provider'] ?? 'openai'));
    }

    public function defaultModel(string $taskType = 'text'): string
    {
        return (string) ($this->config['models'][$taskType]
            ?? $this->config['default_model']
            ?? 'gpt-4o-mini');
    }

    /**
     * Per-worker override: config('ai-providers.workers.{workerType}').
     *
     * @return array{provider: ?string, model: ?string}
     */
    public function forWorker(string $workerType): array
    {
        $override = is_array($this->config['workers'][$workerType] ?? null)
            ? $this->config['workers'][$workerType]
            : [];

        return [
            'provider' => isset($override['provider']) ? (string) $override['provider'] : null,
            'model' => isset($override['model']) ? (string) $override['model'] : null,
        ];
    }

    /**
     * Whether a configured credential exists for the provider. Never returns
     * or logs the key itself.
     */
    public function hasKey(string $name): bool
    {
        if ($name === 'fake') {
            return true;
        }

        return match ($name) {
            'openai' => is_string(config('services.openai.key')) && config('services.openai.key') !== '',
            'deepseek' => is_string(config('services.deepseek.key')) && config('services.deepseek.key') !== '',
            'qwen' => is_string(config('services.qwen.key')) && config('services.qwen.key') !== '',
            'kimi' => is_string(config('services.kimi.key')) && config('services.kimi.key') !== '',
            'groq' => is_string(config('services.groq.key')) && config('services.groq.key') !== '',
            'anthropic' => is_string(config('services.anthropic.key')) && config('services.anthropic.key') !== '',
            'google' => is_string(config('services.google.key')) && config('services.google.key') !== '',
            default => false,
        };
    }

    /**
     * Explicit, capability-checked fallback provider name, or null.
     * Reads config('ai-providers.fallback.{workerType}') then the '*' wildcard.
     */
    public function fallbackFor(?string $workerType, string $capability = 'text'): ?string
    {
        $map = is_array($this->config['fallback'] ?? null) ? $this->config['fallback'] : [];
        $name = $map[$workerType] ?? $map['*'] ?? null;

        if (!is_string($name) || $name === '' || !$this->has($name)) {
            return null;
        }

        try {
            if (!$this->provider($name)->supports($capability)) {
                return null;
            }
        } catch (AiProviderException) {
            return null;
        }

        return $name;
    }

    /**
     * Execute a provider operation with bounded retry + explicit fallback.
     *
     * @param  callable(AIProviderInterface): AiProviderResponse  $operation
     *
     * @throws AiProviderException when every attempt fails or no fallback applies.
     */
    public function attempt(
        callable $operation,
        ?string $preferredProvider = null,
        ?string $workerType = null,
        string $capability = 'text',
    ): AiProviderResponse {
        $providerName = $preferredProvider
            ?: ($this->forWorker($workerType ?? '')['provider'] ?? null)
            ?: (string) ($this->config['default_provider'] ?? 'openai');

        $maxAttempts = max(1, (int) ($this->config['max_attempts'] ?? 3));
        $backoffMs = max(0, (int) ($this->config['retry_backoff_ms'] ?? 200));

        $last = null;

        for ($attempt = 1; $attempt <= $maxAttempts; $attempt++) {
            try {
                return $operation($this->provider($providerName));
            } catch (AiProviderException $e) {
                $last = $e;

                if (!$e->retryable || $attempt === $maxAttempts) {
                    break;
                }

                if ($backoffMs > 0) {
                    usleep($backoffMs * 1000 * $attempt);
                }
            }
        }

        // Explicit fallback ONLY: configured map + capability match + the
        // failure was transient (never fallback after auth/invalid_request).
        $fallback = $last?->retryable
            ? $this->fallbackFor($workerType, $capability)
            : null;

        if ($fallback !== null && $fallback !== $providerName) {
            try {
                return $operation($this->provider($fallback))->withFallback();
            } catch (AiProviderException) {
                // Keep the original error — fallback failure must not mask it.
            }
        }

        throw $last ?? new AiProviderException(
            'Provider attempt failed',
            $providerName,
            false,
            null
        );
    }

    /**
     * Convenience: complete for a worker with its override applied.
     */
    public function completeForWorker(string $workerType, AiProviderRequest $request): AiProviderResponse
    {
        $override = $this->forWorker($workerType);

        if ($override['provider'] !== null || $override['model'] !== null) {
            $request = new AiProviderRequest(
                messages: $request->messages,
                model: $override['model'] ?? $request->model,
                maxTokens: $request->maxTokens,
                temperature: $request->temperature,
                media: $request->media,
                tenantId: $request->tenantId,
                featureType: $request->featureType,
            );
        }

        return $this->attempt(
            fn (AIProviderInterface $provider) => $provider->complete($request),
            $override['provider'],
            $workerType,
        );
    }
}