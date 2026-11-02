<?php

namespace App\Workers\AI;

use App\Events\AI\AiEvent;
use App\Services\AI\Tools\ToolContext;
use App\Services\AI\Tools\ToolRegistry;
use App\Services\AI\Workforce\GrowthOpportunityService;

/**
 * TENANT SUCCESS WORKER (Phase 6.7)
 *
 * The merchant-facing growth assistant behind the "Today" / "Business"
 * dashboard sections. Monitors sales, orders, inventory, customer activity,
 * product and social performance, and surfaces ACTIONABLE opportunities —
 * always computed from real tenant data (never fabricated statistics).
 *
 * All data access flows through ToolRegistry tools granted to
 * tenant-success-worker (READ_* only — it never writes customer data).
 */
class TenantSuccessAiWorker extends AiWorker
{
    protected string $name = 'Tenant Success Worker';

    protected string $type = 'tenant-success-worker';

    public function __construct(
        protected ToolRegistry $registry,
        protected GrowthOpportunityService $opportunities
    ) {}

    protected function execute(AiEvent $event): mixed
    {
        $tenant = $event->tenant;
        $action = $event->payload['action'] ?? ($event->payload['task_type'] ?? 'daily_report');

        return match ($action) {
            'assistant_query' => $this->assistantQuery($tenant, $event),
            'opportunity_sweep' => $this->opportunitySweep($tenant, $event),
            default => $this->dailyReport($tenant, $event),
        };
    }

    /**
     * Answer a merchant question ("Which products should I promote today?")
     * using ONLY real tool data. The returned brief is deterministic and
     * grounded; LLM phrasing can be layered later without changing data flow.
     */
    protected function assistantQuery(\App\Models\Tenant $tenant, AiEvent $event): array
    {
        $ctx = new ToolContext($tenant, $this->type, null, $event->correlationId, null);

        $sales = $this->registry->execute($ctx, 'get_sales_analytics', ['days' => 7]);
        $top = $this->registry->execute($ctx, 'get_top_products', ['days' => 7, 'limit' => 5]);
        $lowStock = $this->registry->execute($ctx, 'get_low_stock_products', ['threshold' => 10]);
        $social = $this->registry->execute($ctx, 'get_social_analytics', ['days' => 7]);

        $insights = [];
        $topProducts = $top['data']['products'] ?? [];

        // Opportunity: best-seller running low -> promote remaining stock.
        foreach ($topProducts as $p) {
            if (($p['stock'] ?? 0) > 0 && ($p['stock'] ?? 0) <= 10) {
                $insights[] = sprintf(
                    '"%s" is your fastest mover with only %d units left. Consider promoting the remaining stock before it sells out.',
                    $p['name'],
                    (int) $p['stock']
                );
            }
        }

        // Opportunity: out-of-stock top sellers -> restock urgency.
        foreach ($topProducts as $p) {
            if (($p['stock'] ?? 0) <= 0) {
                $insights[] = sprintf('"%s" is among your best sellers but is out of stock — restocking it protects this week\'s momentum.', $p['name']);
            }
        }

        // Opportunity: low-stock sweep.
        foreach (($lowStock['data']['products'] ?? []) as $p) {
            if (($p['stock'] ?? 0) > 0) {
                $insights[] = sprintf('"%s" has %d units left (minimum %d).', $p['name'], (int) $p['stock'], (int) $p['min_stock']);
            }
        }

        return [
            'status' => 'success',
            'question' => $event->payload['question'] ?? null,
            'summary' => [
                'revenue_7d' => $sales['data']['revenue'] ?? 0,
                'orders_7d' => $sales['data']['orders'] ?? 0,
                'aov_7d' => $sales['data']['average_order_value'] ?? 0,
                'engagement_7d' => $social['data']['engagement_rate'] ?? 0,
            ],
            'insights' => array_slice($insights, 0, 6),
            'grounded_in_tools' => ['get_sales_analytics', 'get_top_products', 'get_low_stock_products', 'get_social_analytics'],
        ];
    }

    /**
     * Daily business brief persisted as an owner opportunity (SLE feed).
     */
    protected function dailyReport(\App\Models\Tenant $tenant, AiEvent $event): array
    {
        $brief = $this->assistantQuery($tenant, $event);

        if (($brief['status'] ?? '') !== 'success') {
            return $brief;
        }

        if (! empty($brief['insights'])) {
            $this->opportunities->record($tenant, [
                'type' => 'daily_business_brief',
                'title' => 'Your AI business brief for today',
                'description' => implode(' ', array_slice($brief['insights'], 0, 3)),
                'reason' => 'Computed from your live sales, inventory and social data.',
                'priority' => 2,
                'confidence' => 0.9,
                'recommended_action' => ['action' => 'review_daily_brief'],
                'target' => [],
            ]);
        }

        return $brief;
    }

    /**
     * Sweep tenant signals into the opportunity queue (de-duplicated by the
     * GrowthOpportunityService).
     */
    protected function opportunitySweep(\App\Models\Tenant $tenant, AiEvent $event): array
    {
        $ctx = new ToolContext($tenant, $this->type, null, $event->correlationId, null);

        $lowStock = $this->registry->execute($ctx, 'get_low_stock_products', ['threshold' => 5]);

        $recorded = 0;

        foreach (($lowStock['data']['products'] ?? []) as $p) {
            $record = $this->opportunities->record($tenant, [
                'type' => 'inventory_low_stock',
                'title' => sprintf('"%s" is running low', $p['name']),
                'description' => sprintf('%d units left (threshold %d).', (int) $p['stock'], (int) $p['min_stock']),
                'reason' => 'Live inventory scan found stock below the minimum threshold.',
                'priority' => 2,
                'confidence' => 0.85,
                'recommended_action' => ['action' => 'restock_or_promote', 'product_id' => $p['product_id']],
                'target' => ['product_id' => $p['product_id']],
            ]);

            if ($record) {
                $recorded++;
            }
        }

        return ['status' => 'success', 'opportunities_recorded' => $recorded];
    }
}
