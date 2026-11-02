<?php

namespace App\Http\Controllers\User;

use App\Http\Controllers\Controller;
use App\Services\AI\Tools\ToolExecutionAuditService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Milestone 10 — merchant inspection + controls for AI tool calls.
 *
 * Read side: paginated execution log + approval queue, always served through
 * ToolExecutionAuditService::present() so redaction is unconditional.
 * Control side: approve / deny / replay — each resolves at most once
 * (atomic claim) and re-runs every permission/schema gate on execution.
 * Tenant is taken from the authenticated user only; uid lookups are
 * tenant-scoped, so foreign rows 404 rather than leak existence.
 */
class AiToolAuditController extends Controller
{
    public function index(Request $request, ToolExecutionAuditService $audit): JsonResponse
    {
        $user = auth_user('web');
        if (! $user || ! $user->tenant_id) {
            return response()->json(['status' => false, 'message' => 'No store context.'], 403);
        }

        $page = $audit->list($user->tenant, $request->only([
            'worker', 'tool_name', 'status', 'correlation_id', 'from', 'to', 'per_page',
        ]));

        return response()->json([
            'status' => true,
            'executions' => $page->items(),
            'meta' => [
                'current_page' => $page->currentPage(),
                'last_page' => $page->lastPage(),
                'per_page' => $page->perPage(),
                'total' => $page->total(),
            ],
        ]);
    }

    public function approvals(ToolExecutionAuditService $audit): JsonResponse
    {
        $user = auth_user('web');
        if (! $user || ! $user->tenant_id) {
            return response()->json(['status' => false, 'message' => 'No store context.'], 403);
        }

        return response()->json([
            'status' => true,
            'approvals' => $audit->approvals($user->tenant),
        ]);
    }

    public function show(string $uid, ToolExecutionAuditService $audit): JsonResponse
    {
        [$user, $execution] = $this->resolve($uid, $audit);
        if (! $user) {
            return response()->json(['status' => false, 'message' => 'No store context.'], 403);
        }
        if (! $execution) {
            return response()->json(['status' => false, 'message' => 'Execution not found.'], 404);
        }

        return response()->json(['status' => true, 'execution' => $audit->present($execution)]);
    }

    public function approve(string $uid, ToolExecutionAuditService $audit): JsonResponse
    {
        [$user, $execution] = $this->resolve($uid, $audit);
        if (! $user) {
            return response()->json(['status' => false, 'message' => 'No store context.'], 403);
        }
        if (! $execution) {
            return response()->json(['status' => false, 'message' => 'Execution not found.'], 404);
        }

        $outcome = $audit->approve($user->tenant, $execution, $user);

        if ($outcome['ok']) {
            return response()->json([
                'status' => true,
                'result' => $outcome['result'],
                'execution' => $outcome['execution'],
            ]);
        }

        // Claimed but gate-denied/failed after claim: include the tool result
        // for diagnosis (already redacted via present()/the result envelope).
        return response()->json([
            'status' => false,
            'error' => $outcome['error'] ?? 'execution_failed',
            'message' => $outcome['message'] ?? ($outcome['result']['message'] ?? 'The approved action could not be completed.'),
            'result' => $outcome['result'] ?? null,
            'execution' => $outcome['execution'] ?? null,
        ], 409);
    }

    public function deny(string $uid, ToolExecutionAuditService $audit): JsonResponse
    {
        [$user, $execution] = $this->resolve($uid, $audit);
        if (! $user) {
            return response()->json(['status' => false, 'message' => 'No store context.'], 403);
        }
        if (! $execution) {
            return response()->json(['status' => false, 'message' => 'Execution not found.'], 404);
        }

        $outcome = $audit->deny($user->tenant, $execution, $user);

        return response()->json(
            $outcome['ok']
                ? ['status' => true, 'execution' => $outcome['execution']]
                : ['status' => false, 'error' => $outcome['error'], 'message' => $outcome['message']],
            $outcome['ok'] ? 200 : 409
        );
    }

    public function replay(string $uid, ToolExecutionAuditService $audit): JsonResponse
    {
        [$user, $execution] = $this->resolve($uid, $audit);
        if (! $user) {
            return response()->json(['status' => false, 'message' => 'No store context.'], 403);
        }
        if (! $execution) {
            return response()->json(['status' => false, 'message' => 'Execution not found.'], 404);
        }

        $outcome = $audit->replay($user->tenant, $execution, $user);

        return response()->json(
            $outcome['ok']
                ? ['status' => true, 'result' => $outcome['result'], 'execution' => $outcome['execution']]
                : ['status' => false, 'error' => $outcome['error'], 'message' => $outcome['message']],
            $outcome['ok'] ? 200 : 409
        );
    }

    /** @return array{0: ?\App\Models\User, 1: ?\App\Models\AI\AiToolExecution} */
    private function resolve(string $uid, ToolExecutionAuditService $audit): array
    {
        $user = auth_user('web');
        if (! $user || ! $user->tenant_id) {
            return [null, null];
        }

        return [$user, $audit->find($user->tenant, $uid)];
    }
}