<?php

namespace App\Services\AI;

use App\Contracts\AI\AiProviderRequest;
use App\Contracts\AI\AIProviderInterface;
use App\Services\AI\Providers\AiProviderException;
use App\Services\AI\Providers\AiProviderManager;
use App\Services\AI\Tools\ToolContext;
use App\Services\AI\Tools\ToolRegistry;

/**
 * Bounded LLM tool-calling loop (Milestone 6, gap B2).
 *
 * The model may only request tools whose schemas were offered via
 * ToolRegistry::schemasForWorker() — every proposed call is executed through
 * ToolRegistry::execute(), which independently re-checks registration,
 * permission, schema and approval policy. A model-generated plan is never
 * treated as authorization.
 *
 * Hard limits: max steps (capped 10), per-call max_tokens, cumulative token
 * budget, and length-capped tool results fed back to the model. Tool results
 * are appended as user-role TOOL_RESULT blocks (data, never instructions) —
 * the OpenAI adapter currently supports {role, content} messages only.
 */
class AiToolLoopService
{
    public function __construct(
        protected ToolRegistry $registry,
        protected AiProviderManager $providers,
    ) {}

    /**
     * @param  array<int, array{role: string, content: string}>  $messages
     * @param  array{provider?: ?string, model?: ?string, max_steps?: int, max_tokens?: int, token_budget?: int}  $options
     * @return array{success: bool, response: string, steps: int, tool_calls: array, tokens_used: int, finish_reason: string, error?: string}
     */
    public function run(ToolContext $ctx, array $messages, array $options = []): array
    {
        $config = (array) config('ai-providers.tool_loop', []);

        $maxSteps = min(10, max(1, (int) ($options['max_steps'] ?? ($config['max_steps'] ?? 5))));
        $maxTokens = min(4000, max(64, (int) ($options['max_tokens'] ?? ($config['max_tokens_per_call'] ?? 800))));
        $budget = max($maxTokens, (int) ($options['token_budget'] ?? ($config['token_budget'] ?? 8000)));
        $resultCap = max(500, (int) ($config['max_result_chars'] ?? 4000));

        $schemas = $this->registry->schemasForWorker($ctx->workerType);

        if ($schemas === []) {
            return $this->outcome(false, '', 0, [], 0, 'no_tools_available',
                "Worker '{$ctx->workerType}' has no authorized tools.");
        }

        // Only schemasForWorker() output is ever offered to the model; the
        // registry re-validates permission independently on every call.
        $history = $messages;
        $executed = [];
        $totalTokens = 0;
        $content = '';

        for ($step = 1; $step <= $maxSteps; $step++) {
            try {
                $response = $this->providers->attempt(
                    fn (AIProviderInterface $provider) => $provider->completeWithTools(
                        new AiProviderRequest(
                            messages: $history,
                            model: (string) ($options['model'] ?? $this->providers->defaultModel('text')),
                            maxTokens: $maxTokens,
                            tenantId: $ctx->tenant->id,
                            featureType: 'tool_loop:'.$ctx->workerType,
                        ),
                        $schemas,
                    ),
                    $options['provider'] ?? null,
                    $ctx->workerType,
                    'tool_calling',
                );
            } catch (AiProviderException $e) {
                return $this->outcome(false, $content, max(0, $step - 1), $executed, $totalTokens, 'provider_error',
                    $e->getMessage());
            }


            $totalTokens += $response->totalTokens;
            $content = $response->content !== '' ? $response->content : $content;

            if ($response->toolCalls === []) {
                return $this->outcome(true, $content, $step, $executed, $totalTokens, 'stop');
            }

            $history[] = ['role' => 'assistant', 'content' => $response->content !== '' ? $response->content : '(tool request)'];

            foreach ($response->toolCalls as $call) {
                $name = (string) ($call['name'] ?? '');
                $args = $call['arguments'] ?? [];

                // Unregistered names are never dispatched. Registered names
                // always go through the registry, which independently
                // enforces permission/schema/approval and audits denials —
                // a model hallucinating an unauthorized tool gets an audited
                // PERMISSION_DENIED, not silent execution.
                if ($name === '' || ! $this->registry->has($name)) {
                    $result = [
                        'success' => false,
                        'error_code' => 'UNKNOWN_TOOL',
                        'message' => "The tool '{$name}' is not available to this worker.",
                    ];
                } else {
                    $result = $this->registry->execute($ctx, $name, is_array($args) ? $args : []);
                }

                $executed[] = [
                    'step' => $step,
                    'name' => $name,
                    'success' => (bool) ($result['success'] ?? false),
                    'error_code' => $result['error_code'] ?? null,
                ];

                $history[] = [
                    'role' => 'user',
                    'content' => 'TOOL_RESULT['.$name.']: '
                        .mb_substr((string) json_encode($result, JSON_UNESCAPED_SLASHES), 0, $resultCap),
                ];
            }

            if ($totalTokens >= $budget) {
                return $this->outcome(true, $content, $step, $executed, $totalTokens, 'token_budget_exceeded');
            }
        }

        return $this->outcome(true, $content, $maxSteps, $executed, $totalTokens, 'max_steps_exceeded');
    }

    /** @return array{success: bool, response: string, steps: int, tool_calls: array, tokens_used: int, finish_reason: string, error?: string} */
    protected function outcome(bool $success, string $content, int $steps, array $toolCalls, int $tokens, string $reason, ?string $error = null): array
    {
        $out = [
            'success' => $success,
            'response' => $content,
            'steps' => $steps,
            'tool_calls' => $toolCalls,
            'tokens_used' => $tokens,
            'finish_reason' => $reason,
        ];

        if ($error !== null) {
            $out['error'] = $error;
        }

        return $out;
    }
}
