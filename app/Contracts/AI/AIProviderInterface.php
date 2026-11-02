<?php

namespace App\Contracts\AI;

/**
 * AI provider abstraction (Milestone 2).
 *
 * Provider-specific payloads stay inside adapters. Workers and commerce
 * services program against this interface only — never against OpenAI,
 * Anthropic, Google, or any vendor SDK directly.
 *
 * Migration target for gap A1: the duplicated `callAiProvider()` /
 * `generateText()` / `getApiKey()` copies in ContentWorker, SeoWorker,
 * SmoWorker and CustomerSuccessWorker.
 */
interface AIProviderInterface
{
    /**
     * Canonical provider name: 'openai', 'anthropic', 'google', 'fake', ...
     */
    public function name(): string;

    /**
     * Capability detection. Known capabilities:
     *  - text, multimodal, tool_calling, structured_output, streaming
     */
    public function supports(string $capability): bool;

    /**
     * Plain text / multimodal completion.
     */
    public function complete(AiProviderRequest $request): AiProviderResponse;

    /**
     * Completion with tool/function calling. The model may only request
     * tools whose schemas are passed in — server-side validation and
     * execution stays with ToolRegistry (orchestration loop lands M6).
     *
     * @return AiProviderResponse with ->toolCalls populated when the model
     *                              requests tool execution.
     */
    public function completeWithTools(AiProviderRequest $request, array $toolSchemas): AiProviderResponse;

    /**
     * Structured-output completion. $jsonSchema constrains the decoded
     * payload returned in AiProviderResponse::$structured.
     */
    public function completeStructured(AiProviderRequest $request, array $jsonSchema): AiProviderResponse;

    /**
     * Streaming completion. Each emitted chunk is an AiProviderResponse
     * with isStreamChunk=true and a partial content delta.
     *
     * @return iterable<AiProviderResponse>
     */
    public function stream(AiProviderRequest $request): iterable;
}
