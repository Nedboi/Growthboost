<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\AI\AiToolExecution;
use App\Models\Tenant;
use App\Services\AI\AiOrchestrator;
use App\Services\AI\Tools\ToolContext;
use App\Services\AI\Tools\ToolRegistry;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

/**
 * GrowthBoost AI Assistant (Phase 17).
 *
 * The merchant-facing entry point into the AI workforce — surfaced inside
 * the EXISTING dashboard (Today / AI / Business sections), not a separate
 * AI dashboard.
 *
 * Security:
 *   - Tenant resolved server-side from the authenticated user (never input).
 *   - Rate limited per user via the 'ai-assistant' limiter.
 *   - The question is classified deterministically to a task type; the
 *     orchestrator picks the worker; all data comes from ToolRegistry tools.
 *   - Recent tool executions shown to the merchant never contain secrets.
 */
class AiAssistantController extends Controller
{
    /** Merchant question -> orchestrator task type (deterministic routing). */
    protected array $intentMap = [
        'promote' => 'growth.assistant_query',
        'sell' => 'growth.assistant_query',
        'best' => 'growth.assistant_query',
        'top' => 'growth.assistant_query',
        'stock' => 'inventory.low_stock_scan',
        'inventory' => 'inventory.low_stock_scan',
        'restock' => 'inventory.low_stock_scan',
        'customer' => 'customer.intelligence_refresh',
        'segment' => 'customer.intelligence_refresh',
        'seo' => 'seo.optimize_product',
        'caption' => 'social.content_optimize',
        'hashtag' => 'social.content_optimize',
        'social' => 'social.content_optimize',
        'recommend' => 'recommendation.generate',
        'cross-sell' => 'recommendation.generate',
        'upsell' => 'recommendation.generate',

        // Phase 3 — Instagram content generation (donor capabilities).
        'reel' => 'social.content_generate',
        'reels' => 'social.content_generate',
        'script' => 'social.content_generate',
        'carousel' => 'social.content_generate',
        'story' => 'social.content_generate',
        'stories' => 'social.content_generate',
        'repurpose' => 'social.content_generate',
        'repurpos' => 'social.content_generate',
        'audit' => 'social.content_audit',
    ];

    public function __construct(
        protected AiOrchestrator $orchestrator,
        protected ToolRegistry $registry
    ) {}

    /**
     * POST /api/ai/assistant/ask  { question: string }
     */
    public function ask(Request $request): JsonResponse
    {
        $request->validate([
            'question' => ['required', 'string', 'min:3', 'max:500'],
        ]);

        $tenant = $this->resolveTenant($request);
        $question = strip_tags((string) $request->input('question'));

        $taskType = $this->classify($question);

        $payload = [
            'question' => $question,
            'user_id' => Auth::id() ?? $request->user()?->id,
        ];

        // Phase 3 — map content-generation/audit task types to worker actions.
        if ($taskType === 'social.content_generate') {
            $payload['action'] = $this->resolveContentGenerateAction($question);
        } elseif ($taskType === 'social.content_audit') {
            $payload['action'] = 'audit_content';
        }

        $outcome = $this->orchestrator->dispatchTask($tenant, $taskType, $payload);

        return response()->json([
            'status' => 'success',
            'data' => [
                'question' => $question,
                'task_type' => $taskType,
                'worker' => $outcome['worker'] ?? null,
                'answer' => $this->formatAnswer($outcome),
                'insights' => $outcome['result']['insights'] ?? [],
                'summary' => $outcome['result']['summary'] ?? [],
            ],
        ]);
    }

    /**
     * GET /api/ai/assistant/tools
     * The tool schemas available to the merchant's assistant worker.
     */
    public function tools(Request $request): JsonResponse
    {
        $tenant = $this->resolveTenant($request);

        return response()->json([
            'status' => 'success',
            'data' => [
                'worker' => 'tenant-success-worker',
                'tools' => $this->orchestrator->toolSchemasForWorker('tenant-success-worker'),
                'recent_activity' => $this->recentActivity($tenant),
            ],
        ]);
    }

    /**
     * Deterministic intent classification (no LLM in the request path).
     */
    protected function classify(string $question): string
    {
        $q = mb_strtolower($question);

        foreach ($this->intentMap as $keyword => $taskType) {
            if (str_contains($q, $keyword)) {
                return $taskType;
            }
        }

        return 'growth.assistant_query';
    }

    /**
     * Determine the specific content-generation action from the question.
     * Defaults to reel script generation when the intent is ambiguous.
     */
    protected function resolveContentGenerateAction(string $question): string
    {
        $q = mb_strtolower($question);

        if (str_contains($q, 'carousel')) {
            return 'create_carousel';
        }
        if (str_contains($q, 'story') || str_contains($q, 'stories')) {
            return 'create_story';
        }
        if (str_contains($q, 'repurpose') || str_contains($q, 'repurpos')) {
            return 'repurpose_content';
        }
        // Default: reel script
        return 'generate_reel_script';
    }

    /**
     * Human-readable, grounded answer from the worker's tool results.
     */
    protected function formatAnswer(array $outcome): string
    {
        if (($outcome['status'] ?? '') === 'skipped') {
            return 'The assistant worker is currently disabled in your AI settings. Enable it to get insights.';
        }

        if (($outcome['status'] ?? '') === 'failed') {
            return 'I could not complete that analysis right now. Please try again shortly.';
        }

        $insights = $outcome['result']['insights'] ?? [];

        if (empty($insights)) {
            return 'I analyzed your store data but found no urgent actions today. Keep your catalog and stock up to date and check back after the next orders.';
        }

        return implode(' ', $insights);
    }

    /**
     * Last tool executions for this tenant (merchant-visible audit trail).
     */
    protected function recentActivity(Tenant $tenant, int $limit = 8): array
    {
        return AiToolExecution::where('tenant_id', $tenant->id)
            ->orderByDesc('created_at')
            ->limit($limit)
            ->get(['tool_name', 'worker', 'execution_status', 'result_summary', 'created_at'])
            ->map(fn ($row) => [
                'tool' => $row->tool_name,
                'worker' => $row->worker,
                'status' => $row->execution_status,
                'summary' => $row->result_summary,
                'at' => $row->created_at?->toIso8601String(),
            ])->all();
    }

    /**
     * Resolve the tenant from the authenticated user (never user input).
     */
    protected function resolveTenant(Request $request): Tenant
    {
        $user = Auth::user() ?? $request->user('web') ?? $request->user();

        if ($user && $user->tenant_id) {
            return $user->tenant;
        }

        // Web-guard users resolve only their own tenant; never fall back to
        // another tenant's data (tenant isolation is non-negotiable).
        if ($user) {
            $owned = $user->tenant;
            if ($owned) {
                return $owned;
            }
        }

        $tenant = app('tenant');

        if ($tenant) {
            return $tenant;
        }

        abort(403, 'Tenant not resolved');
    }
}
