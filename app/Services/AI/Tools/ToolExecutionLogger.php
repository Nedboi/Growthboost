<?php

namespace App\Services\AI\Tools;

use App\Models\AI\AiToolExecution;
use App\Models\Tenant;
use Illuminate\Support\Arr;

/**
 * AI tool execution logger (Phase 12).
 *
 * Persists every tool call (granted, denied, failed, approval-pending) to
 * ai_tool_executions. Arguments are stored as a salted hash + sanitized
 * reference keys only. NEVER logs:
 *   - raw access tokens / OAuth secrets
 *   - passwords or private credentials
 *   - message bodies or customer-sensitive content
 */
class ToolExecutionLogger
{
    /** Argument keys safe enough to persist for debugging. */
    protected array $safeArgumentKeys = [
        'product_id', 'draft_id', 'order_id', 'user_id', 'cart_id',
        'social_content_id', 'platform', 'query', 'category', 'days',
        'limit', 'status', 'threshold', 'source',
    ];

    public function record(
        ToolContext $context,
        string $toolName,
        array $arguments,
        ToolResult $result,
        int $durationMs,
        string $status,
        ?int $replayedFromId = null
    ): array {
        try {
            AiToolExecution::create([
                'tenant_id' => $context->tenant->id,
                'user_id' => $context->userId,
                'worker' => $context->workerType,
                'tool_name' => $toolName,
                'arguments_hash' => $this->hash($context, $toolName, $arguments),
                'arguments_reference' => $this->sanitizeArguments($arguments),
                'execution_status' => $status,
                'result_summary' => $this->summarize($result),
                'error_code' => $result->success ? null : $result->errorCode,
                'error' => $result->success ? null : \Illuminate\Support\Str::limit($result->message, 255),
                'duration_ms' => $durationMs,
                'correlation_id' => $context->correlationId,
                'replayed_from_id' => $replayedFromId,
            ]);
        } catch (\Throwable $e) {
            // Logging must never break tool execution.
            report($e);
        }

        return $result->toArray();
    }

    /**
     * Record an approval-pending action (HIGH_RISK_WRITE / PUBLISH denied
     * pending merchant confirmation) and return the approval reference.
     */
    public function recordApprovalPending(ToolContext $context, string $toolName, array $arguments): string
    {
        $approvalId = (string) \Illuminate\Support\Str::uuid();

        try {
            AiToolExecution::create([
                'tenant_id' => $context->tenant->id,
                'user_id' => $context->userId,
                'worker' => $context->workerType,
                'tool_name' => $toolName,
                'arguments_hash' => $this->hash($context, $toolName, $arguments),
                'arguments_reference' => $this->sanitizeArguments($arguments),
                'execution_status' => 'approval_pending',
                'result_summary' => 'Awaiting merchant approval',
                'error_code' => null,
                'error' => null,
                'duration_ms' => 0,
                'correlation_id' => $context->correlationId,
                'approval_id' => $approvalId,
            ]);
        } catch (\Throwable $e) {
            report($e);
        }

        return $approvalId;
    }

    protected function hash(ToolContext $context, string $toolName, array $arguments): string
    {
        // Tenant salt prevents cross-tenant argument-hash correlation.
        return hash_hmac('sha256', $toolName.'|'.json_encode($arguments), 'ai-tool-args:'.$context->tenant->id);
    }

    protected function sanitizeArguments(array $arguments): array
    {
        return Arr::only($arguments, $this->safeArgumentKeys);
    }

    protected function summarize(ToolResult $result): string
    {
        if ($result->success) {
            return \Illuminate\Support\Str::limit($result->message, 120);
        }

        return \Illuminate\Support\Str::limit($result->errorCode.': '.$result->message, 120);
    }
}
