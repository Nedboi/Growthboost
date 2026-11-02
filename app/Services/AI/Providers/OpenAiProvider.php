<?php

namespace App\Services\AI\Providers;

use App\Contracts\AI\AiProviderRequest;
use App\Contracts\AI\AiProviderResponse;
use App\Contracts\AI\AIProviderInterface;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Response as HttpResponse;
use Illuminate\Support\Facades\Http;

/**
 * OpenAI adapter (Milestone 2).
 *
 * The ONLY place provider-specific payload shapes live. Translates the
 * provider-agnostic AiProviderRequest into the OpenAI chat/completions
 * payload and normalizes the vendor response into AiProviderResponse.
 * Errors normalize to AiProviderException; retryable only for
 * 408/409/429/5xx and transport failures.
 *
 * Key source: config('services.openai.key') — same key AiEngineService
 * uses. Legacy workers read config('services.openai.api_key') which never
 * existed, so they always failed with "API key not configured" (gap A1);
 * this adapter fixes that.
 */
class OpenAiProvider implements AIProviderInterface
{
    protected const BASE_URL = 'https://api.openai.com/v1';

    /** HTTP statuses eligible for bounded retry (transient). */
    protected const RETRYABLE_STATUSES = [408, 409, 429, 500, 502, 503, 504];

    protected const CAPABILITIES = ['text', 'multimodal', 'tool_calling', 'structured_output', 'streaming'];

    public function __construct(
        protected ?string $apiKey = null,
        protected int $timeoutSeconds = 30,
    ) {}

    public function name(): string
    {
        return 'openai';
    }

    public function supports(string $capability): bool
    {
        return in_array($capability, self::CAPABILITIES, true);
    }

    public function complete(AiProviderRequest $request): AiProviderResponse
    {
        return $this->postChat($request);
    }

    public function completeWithTools(AiProviderRequest $request, array $toolSchemas): AiProviderResponse
    {
        return $this->postChat($request, toolSchemas: $toolSchemas);
    }

    public function completeStructured(AiProviderRequest $request, array $jsonSchema): AiProviderResponse
    {
        return $this->postChat($request, jsonSchema: $jsonSchema);
    }

    public function stream(AiProviderRequest $request): iterable
    {
        $key = $this->key();

        $payload = $request->toArray();
        $payload['stream'] = true;

        try {
            $response = Http::withToken($key)
                ->withOptions(['stream' => true])
                ->timeout($this->timeoutSeconds)
                ->acceptJson()
                ->post(self::BASE_URL . '/chat/completions', $payload);
        } catch (ConnectionException $e) {
            throw new AiProviderException(
                'Network error contacting OpenAI',
                $this->name(),
                true,
                null,
                $e
            );
        }

        if ($response->failed()) {
            throw $this->normalize($response);
        }

        $buffer = '';
        $content = '';
        $model = $request->model;
        $body = $response->toPsrResponse()->getBody();

        while (!$body->eof()) {
            $buffer .= $body->read(2048);

            while (($pos = strpos($buffer, "\n")) !== false) {
                $line = trim(substr($buffer, 0, $pos));
                $buffer = substr($buffer, $pos + 1);

                if ($line === '' || !str_starts_with($line, 'data:')) {
                    continue;
                }

                $data = trim(substr($line, 5));

                if ($data === '[DONE]') {
                    yield new AiProviderResponse(
                        content: $content,
                        provider: $this->name(),
                        model: $model,
                        isStreamChunk: true,
                        finishReason: 'stop',
                    );

                    return;
                }

                $decoded = json_decode($data, true);
                if (!is_array($decoded)) {
                    continue;
                }

                $model = $decoded['model'] ?? $model;
                $delta = $decoded['choices'][0]['delta']['content'] ?? '';
                if (!is_string($delta) || $delta === '') {
                    continue;
                }

                $content .= $delta;

                yield new AiProviderResponse(
                    content: $delta,
                    provider: $this->name(),
                    model: $model,
                    isStreamChunk: true,
                );
            }
        }

        yield new AiProviderResponse(
            content: $content,
            provider: $this->name(),
            model: $model,
            isStreamChunk: true,
            finishReason: 'stop',
        );
    }

    /**
     * Shared POST for complete / tools / structured.
     *
     * @param  array<int, array<string, mixed>>  $toolSchemas
     * @param  array<string, mixed>  $jsonSchema
     */
    protected function postChat(
        AiProviderRequest $request,
        array $toolSchemas = [],
        ?array $jsonSchema = null,
    ): AiProviderResponse {
        $key = $this->key();

        $payload = $request->toArray();

        if ($jsonSchema !== null) {
            // json_object mode requires the schema to be described in a message.
            $payload['messages'][] = [
                'role' => 'system',
                'content' => 'Return only valid JSON that conforms to this JSON Schema: '
                    . json_encode($jsonSchema, JSON_UNESCAPED_SLASHES),
            ];
            $payload['response_format'] = ['type' => 'json_object'];
        }

        if ($toolSchemas !== []) {
            $payload['tools'] = $toolSchemas;
            $payload['tool_choice'] = 'auto';
        }

        try {
            $response = Http::withToken($key)
                ->timeout($this->timeoutSeconds)
                ->acceptJson()
                ->post(self::BASE_URL . '/chat/completions', $payload);
        } catch (ConnectionException $e) {
            throw new AiProviderException(
                'Network error contacting OpenAI',
                $this->name(),
                true,
                null,
                $e
            );
        }

        if ($response->failed()) {
            throw $this->normalize($response);
        }

        $data = $response->json();

        if (!is_array($data)) {
            throw new AiProviderException('Malformed response from OpenAI', $this->name(), false, 200);
        }

        $choice = $data['choices'][0] ?? [];
        $message = is_array($choice['message'] ?? null) ? $choice['message'] : [];
        $content = isset($message['content']) && is_string($message['content']) ? $message['content'] : '';
        $usage = is_array($data['usage'] ?? null) ? $data['usage'] : [];

        $toolCalls = [];
        foreach ($message['tool_calls'] ?? [] as $call) {
            if (!is_array($call)) {
                continue;
            }
            $args = json_decode((string) ($call['function']['arguments'] ?? '{}'), true);
            $toolCalls[] = [
                'id' => (string) ($call['id'] ?? ''),
                'name' => (string) ($call['function']['name'] ?? ''),
                'arguments' => is_array($args) ? $args : [],
            ];
        }

        $structured = null;
        if ($jsonSchema !== null) {
            $decoded = json_decode($content, true);
            $structured = is_array($decoded) ? $decoded : null;
        }

        return new AiProviderResponse(
            content: $content,
            promptTokens: (int) ($usage['prompt_tokens'] ?? 0),
            completionTokens: (int) ($usage['completion_tokens'] ?? 0),
            totalTokens: (int) ($usage['total_tokens'] ?? 0),
            provider: $this->name(),
            model: (string) ($data['model'] ?? $request->model),
            messages: [['role' => 'assistant', 'content' => $content]],
            toolCalls: $toolCalls,
            structured: $structured,
            finishReason: isset($choice['finish_reason']) ? (string) $choice['finish_reason'] : null,
            // Minimal metadata only — never keys, never full payload.
            raw: ['id' => isset($data['id']) ? (string) $data['id'] : null],
        );
    }

    protected function key(): string
    {
        $key = $this->apiKey ?? config('services.openai.key');

        if (!is_string($key) || $key === '') {
            throw AiProviderException::missingKey($this->name());
        }

        return $key;
    }

    /**
     * Normalize an HTTP failure. Vendor error text is truncated and never
     * accompanied by headers/keys/full bodies in the exception message.
     */
    protected function normalize(HttpResponse $response): AiProviderException
    {
        $status = $response->status();
        $json = $response->json();
        $vendorMessage = null;

        if (is_array($json)) {
            $vendorMessage = $json['error']['message'] ?? null;
        }

        $message = is_string($vendorMessage) && $vendorMessage !== ''
            ? mb_substr($vendorMessage, 0, 300)
            : "OpenAI request failed with HTTP {$status}";

        $retryable = in_array($status, self::RETRYABLE_STATUSES, true);

        return new AiProviderException($message, $this->name(), $retryable, $status);
    }
}