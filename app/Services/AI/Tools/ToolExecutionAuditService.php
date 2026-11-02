<?php

namespace App\Services\AI\Tools;

use App\Models\AI\AiToolExecution;
use App\Models\Tenant;
use App\Models\User;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;

/**
 * Milestone 10 — admin inspection + retry/replay controls for AI tool calls.
 *
 * Surfaces the ai_tool_executions audit log (previously write-only) to the
 * merchant dashboard with defense-in-depth secret redaction: rows are
 * whitelist-only at write time (ToolExecutionLogger) AND every read passes
 * through redact() so even a poisoned row can never leak credentials.
 *
 * Controls: approvals() queue; approve() = atomic once-only claim then
 * execute under permission + schema gates (human approval satisfies the
 * worker-mode gate only); deny() = claim without execution; replay() =
 * re-run through the COMPLETE ToolRegistry gate (see part 2).
 */
class ToolExecutionAuditService
{
    /** Keys never echoed back — matched case-insensitively at any depth. */
    protected string $secretKeyPattern = '/token|secret|password|passwd|api[_-]?key|authorization|bearer|credential|signature|otp|private/i';

    /** Value shapes that look like live credentials regardless of key name. */
    protected string $secretValuePattern = '/\bBearer\s+\S+|\bsk-[A-Za-z0-9_-]{8,}|\beyJ[A-Za-z0-9_-]{8,}\.[A-Za-z0-9_-]{8,}/';

    /** Filtering + pagination for the execution log (tenant-scoped). */
    public function list(Tenant $tenant, array $filters = []): LengthAwarePaginator
    {
        $query = AiToolExecution::where('tenant_id', $tenant->id)
            ->orderByDesc('created_at')
            ->orderByDesc('id');

        foreach (['worker', 'tool_name', 'correlation_id'] as $column) {
            if (!empty($filters[$column])) {
                $query->where($column, $filters[$column]);
            }
        }
        if (!empty($filters['status'])) {
            $query->where('execution_status', $filters['status']);
        }
        if (!empty($filters['from'])) {
            $query->where('created_at', '>=', $filters['from']);
        }
        if (!empty($filters['to'])) {
            $query->where('created_at', '<=', $filters['to']);
        }

        return $query->paginate(min((int) ($filters['per_page'] ?? 25), 100))
            ->through(fn (AiToolExecution $row) => $this->present($row));
    }

    /** Unresolved approval-pending rows (merchant action queue). */
    public function approvals(Tenant $tenant): array
    {
        return AiToolExecution::where('tenant_id', $tenant->id)
            ->where('execution_status', AiToolExecution::STATUS_APPROVAL_PENDING)
            ->whereNull('resolution')
            ->orderBy('created_at')
            ->get()
            ->map(fn (AiToolExecution $row) => $this->present($row))
            ->all();
    }

    /** Tenant-scoped fetch by uid — null hides the row from other tenants. */
    public function find(Tenant $tenant, string $uid): ?AiToolExecution
    {
        return AiToolExecution::where('tenant_id', $tenant->id)
            ->where('uid', $uid)
            ->first();
    }

    /**
     * Approve a pending approval exactly once (atomic claim), then execute
     * the tool. Permission + schema gates ALWAYS re-run — approval only
     * satisfies the worker-mode gate; it can never widen the tool scope.
     */
    public function approve(Tenant $tenant, AiToolExecution $execution, User $actor): array
    {
        if ($execution->execution_status !== AiToolExecution::STATUS_APPROVAL_PENDING) {
            return ['ok' => false, 'error' => 'not_pending', 'message' => 'Only approval-pending actions can be approved.'];
        }

        $claimed = $this->claim($tenant, $execution, AiToolExecution::RESOLUTION_APPROVED, $actor);
        if ($claimed === 0) {
            return ['ok' => false, 'error' => 'already_resolved', 'message' => 'This approval has already been resolved.'];
        }

        $arguments = (array) ($execution->arguments_reference ?? []);
        $context = new ToolContext(
            $tenant,
            $execution->worker,
            $execution->user_id,
            'approval:'.$execution->uid
        );

        $tool = app(ToolRegistry::class)->get($execution->tool_name);

        if (!$tool) {
            $result = ToolResult::error('UNKNOWN_TOOL', "The tool '{$execution->tool_name}' is no longer registered.");
            $status = 'denied';
        } elseif (!in_array($tool->permission, ToolPermission::forWorker($context->workerType), true)) {
            $result = ToolResult::error('PERMISSION_DENIED', "Worker '{$context->workerType}' is not authorized to use '{$execution->tool_name}'.");
            $status = 'denied';
        } else {
            $validation = app(ToolArgumentValidator::class)->validate($tool, $arguments);
            if ($validation !== true) {
                $result = ToolResult::error('INVALID_INPUT', $validation);
                $status = 'failed';
            } else {
                $startedAt = microtime(true);
                try {
                    $result = $tool->handle($context, $arguments);
                } catch (\Throwable $e) {
                    report($e);
                    $result = ToolResult::error('TOOL_EXECUTION_FAILED', 'The approved action failed. The incident has been logged.');
                }
                $durationMs = (int) ((microtime(true) - $startedAt) * 1000);
                $status = $result->success ? 'success' : 'failed';
                $row = $this->log($context, $execution, $arguments, $result, $durationMs, $status);

                return ['ok' => $result->success, 'result' => $result->toArray(), 'execution' => $row ? $this->present($row) : null];
            }
        }

        $row = $this->log($context, $execution, $arguments, $result, 0, $status);

        return ['ok' => false, 'result' => $result->toArray(), 'execution' => $row ? $this->present($row) : null];
    }

    /** Deny a pending approval exactly once — nothing is executed. */
    public function deny(Tenant $tenant, AiToolExecution $execution, User $actor): array
    {
        if ($execution->execution_status !== AiToolExecution::STATUS_APPROVAL_PENDING) {
            return ['ok' => false, 'error' => 'not_pending', 'message' => 'Only approval-pending actions can be denied.'];
        }

        $claimed = $this->claim($tenant, $execution, AiToolExecution::RESOLUTION_DENIED, $actor);
        if ($claimed === 0) {
            return ['ok' => false, 'error' => 'already_resolved', 'message' => 'This approval has already been resolved.'];
        }

        $execution->refresh();

        return ['ok' => true, 'execution' => $this->present($execution)];
    }

    /**
     * Re-run a recorded execution through the full ToolRegistry gate with a
     * fresh context. Arguments are rebuilt from arguments_reference (the
     * whitelist-only snapshot), so a replay can never smuggle arguments the
     * logger would not have recorded. Approval-pending rows are excluded —
     * they must go through approve()/deny().
     */
    public function replay(Tenant $tenant, AiToolExecution $execution, User $actor): array
    {
        if ($execution->execution_status === AiToolExecution::STATUS_APPROVAL_PENDING) {
            return ['ok' => false, 'error' => 'use_approval_resolution', 'message' => 'Approve or deny approval-pending actions instead of replaying them.'];
        }

        $arguments = (array) ($execution->arguments_reference ?? []);
        $correlationId = 'replay:'.$execution->uid.':'.bin2hex(random_bytes(4));

        $payload = app(ToolRegistry::class)->execute(
            new ToolContext($tenant, $execution->worker, $execution->user_id, $correlationId),
            $execution->tool_name,
            $arguments
        );

        $fresh = AiToolExecution::where('tenant_id', $tenant->id)
            ->where('correlation_id', $correlationId)
            ->orderByDesc('id')
            ->first();

        if ($fresh) {
            $fresh->update(['replayed_from_id' => $execution->id]);
            $fresh->refresh();
        }

        return ['ok' => true, 'result' => $payload, 'execution' => $fresh ? $this->present($fresh) : null];
    }

    /** Row projection for screens/APIs — always redacted. */
    public function present(AiToolExecution $row): array
    {
        return $this->redact([
            'uid' => $row->uid,
            'worker' => $row->worker,
            'tool_name' => $row->tool_name,
            'execution_status' => $row->execution_status,
            'resolution' => $row->resolution,
            'resolved_by' => $row->resolved_by,
            'resolved_at' => $row->resolved_at?->toIso8601String(),
            'user_id' => $row->user_id,
            'arguments' => $row->arguments_reference ?? [],
            'result_summary' => $row->result_summary,
            'error_code' => $row->error_code,
            'error' => $row->error,
            'duration_ms' => $row->duration_ms,
            'correlation_id' => $row->correlation_id,
            'approval_id' => $row->approval_id,
            'replayed_from_id' => $row->replayed_from_id,
            'created_at' => $row->created_at?->toIso8601String(),
        ]);
    }

    /**
     * Recursive redaction: secret-shaped keys become '[redacted]'; string
     * values matching credential shapes (Bearer..., sk-..., JWTs) are scrubbed.
     */
    public function redact(mixed $value): mixed
    {
        if (is_array($value)) {
            $clean = [];
            foreach ($value as $childKey => $childValue) {
                if (is_string($childKey) && preg_match($this->secretKeyPattern, $childKey)) {
                    $clean[$childKey] = '[redacted]';
                    continue;
                }
                $clean[$childKey] = $this->redact($childValue);
            }

            return $clean;
        }

        if (is_string($value)) {
            return preg_replace($this->secretValuePattern, '[redacted]', $value) ?? $value;
        }

        return $value;
    }

    /** Atomic once-only resolution claim (0 = already resolved elsewhere). */
    protected function claim(Tenant $tenant, AiToolExecution $execution, string $resolution, User $actor): int
    {
        return AiToolExecution::whereKey($execution->id)
            ->where('tenant_id', $tenant->id)
            ->where('execution_status', AiToolExecution::STATUS_APPROVAL_PENDING)
            ->whereNull('resolution')
            ->update([
                'resolution' => $resolution,
                'resolved_by' => $actor->id,
                'resolved_at' => now(),
                'updated_at' => now(),
            ]);
    }

    /** Log the approve/replay outcome row, linked to its origin via replayed_from_id. */
    protected function log(
        ToolContext $context,
        AiToolExecution $origin,
        array $arguments,
        ToolResult $result,
        int $durationMs,
        string $status
    ): ?AiToolExecution {
        app(ToolExecutionLogger::class)->record(
            $context,
            $origin->tool_name,
            $arguments,
            $result,
            $durationMs,
            $status,
            $origin->id
        );

        return AiToolExecution::where('tenant_id', $context->tenant->id)
            ->where('correlation_id', $context->correlationId)
            ->orderByDesc('id')
            ->first();
    }
}