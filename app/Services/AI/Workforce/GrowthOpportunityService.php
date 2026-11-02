<?php

namespace App\Services\AI\Workforce;

use App\Models\AI\AiOpportunity;
use App\Models\Tenant;
use Illuminate\Support\Facades\Log;

/**
 * GrowthOpportunityService
 *
 * Single pipeline for detecting, de-duplicating and persisting business
 * opportunities into `ai_opportunities`. Every worker reports through here
 * so the Command Center shows ONE coherent opportunity list.
 *
 * Opportunity shape:
 *   OPPORTUNITY / WHY IT MATTERS / RECOMMENDED ACTION / TARGET /
 *   EXPECTED OUTCOME / CONFIDENCE
 */
class GrowthOpportunityService
{
    /**
     * Record an opportunity if no equivalent open one exists.
     *
     * @param array{type:string,title:string,description:string,reason:string,
     *              priority?:int,confidence:float,recommended_action:array,
     *              estimated_impact?:float,target?:array,expires_at?:?\DateTimeInterface} $data
     */
    public function record(Tenant $tenant, array $data): ?AiOpportunity
    {
        try {
            $existing = AiOpportunity::where('tenant_id', $tenant->id)
                ->where('type', $data['type'])
                ->whereIn('status', ['pending', 'approved'])
                ->when(!empty($data['target']['user_id'] ?? null), fn ($q) => $q
                    ->whereJsonContains('recommended_action->target->user_id', (int) $data['target']['user_id']))
                ->when(!empty($data['target']['product_id'] ?? null), fn ($q) => $q
                    ->whereJsonContains('recommended_action->target->product_id', (int) $data['target']['product_id']))
                ->first();

            if ($existing) {
                return $existing; // De-duplicate: one open opportunity per subject.
            }

            return AiOpportunity::create([
                'uid' => (string) \Illuminate\Support\Str::uuid(),
                'tenant_id' => $tenant->id,
                'type' => $data['type'],
                'priority' => $data['priority'] ?? 3,
                'confidence' => min(1.0, max(0.0, $data['confidence'])),
                'title' => $data['title'],
                'description' => $data['description'],
                'reason' => $data['reason'],
                'recommended_action' => array_merge(
                    $data['recommended_action'],
                    ['target' => $data['target'] ?? []]
                ),
                'estimated_impact' => $data['estimated_impact'] ?? 0,
                'status' => 'pending',
                'expires_at' => $data['expires_at'] ?? now()->addDays(7),
            ]);
        } catch (\Throwable $e) {
            Log::channel('ai')->warning('Opportunity recording failed', [
                'tenant_id' => $tenant->id,
                'type' => $data['type'] ?? null,
                'error' => $e->getMessage(),
            ]);

            return null;
        }
    }

    /**
     * Mark an opportunity executed with its outcome (learning loop).
     */
    public function markExecuted(AiOpportunity|int $opportunityOrId, array $outcome = []): void
    {
        $opportunity = $opportunityOrId instanceof AiOpportunity
            ? $opportunityOrId
            : AiOpportunity::find($opportunityOrId);

        $opportunity?->update([
            'status' => 'applied',
            'applied_at' => now(),
            'recommended_action' => array_merge(
                $opportunity->recommended_action ?? [],
                ['outcome' => $outcome]
            ),
        ]);
    }

    /**
     * Weekly summary of open opportunities grouped by type (Command Center).
     */
    public function activeSummary(Tenant $tenant): array
    {
        return AiOpportunity::where('tenant_id', $tenant->id)
            ->where('status', 'pending')
            ->where(fn ($q) => $q->whereNull('expires_at')->orWhere('expires_at', '>', now()))
            ->selectRaw('type, count(*) as total, avg(confidence) as avg_confidence')
            ->groupBy('type')
            ->get()
            ->mapWithKeys(fn ($row) => [$row->type => [
                'count' => (int) $row->total,
                'avg_confidence' => round((float) $row->avg_confidence, 2),
            ]])
            ->all();
    }
}