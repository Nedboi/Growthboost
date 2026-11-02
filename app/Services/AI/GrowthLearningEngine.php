<?php

namespace App\Services\AI;

use App\Models\AI\AiLearningRecord;
use App\Models\AI\AiOpportunity;
use App\Models\Tenant;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Log;

class GrowthLearningEngine
{
    public function __construct(
        protected readonly Tenant $tenant
    ) {}

    public static function forTenant(Tenant $tenant): self
    {
        return new self($tenant);
    }

    public function recordOutcome(
        string $eventType,
        array $eventData,
        string $actionType,
        float $beforeScore,
        float $afterScore,
        ?string $resultDescription = null
    ): AiLearningRecord {
        $improvement = $afterScore - $beforeScore;

        $record = AiLearningRecord::create([
            'tenant_id' => $this->tenant->id,
            'event_type' => $eventType,
            'event_data' => $eventData,
            'action_type' => $actionType,
            'outcome_score_before' => $beforeScore,
            'outcome_score_after' => $afterScore,
            'conversion_improvement' => $improvement,
            'result_description' => $resultDescription,
        ]);

        Log::channel('ai')->info('AI learning record created', [
            'tenant_id' => $this->tenant->id,
            'event_type' => $eventType,
            'improvement' => $improvement,
        ]);

        return $record;
    }

    public function recordRecommendation(
        string $recommendationType,
        array $recommendation,
        bool $accepted
    ): void {
        $status = $accepted ? 'accepted' : 'rejected';

        $opportunity = AiOpportunity::where('tenant_id', $this->tenant->id)
            ->where('type', $recommendationType)
            ->where('title', $recommendation['title'] ?? '')
            ->first();

        if ($opportunity) {
            if ($accepted) {
                $opportunity->approve();
            } else {
                $opportunity->dismiss();
            }
        }

        $title = $recommendation['title'] ?? 'N/A';

        $this->recordOutcome(
            "recommendation.{$recommendationType}",
            $recommendation,
            "recommendation_{$status}",
            0,
            $accepted ? 1 : 0,
            "Recommendation {$status}: {$title}"
        );
    }

    public function recordCustomerInteraction(
        int $customerId,
        string $interactionType,
        array $context
    ): void {
        $this->recordOutcome(
            'customer_interaction',
            array_merge(['customer_id' => $customerId], $context),
            "interaction_{$interactionType}",
            0,
            1,
            "Customer interaction: {$interactionType}"
        );
    }

    public function recordProductResponse(
        int $productId,
        string $responseType,
        array $metrics
    ): void {
        $this->recordOutcome(
            'product_response',
            array_merge(['product_id' => $productId], $metrics),
            "response_{$responseType}",
            0,
            1,
            "Product response: {$responseType}"
        );
    }

    public function getPatternInsights(string $eventType): Collection
    {
        return AiLearningRecord::where('tenant_id', $this->tenant->id)
            ->where('event_type', $eventType)
            ->orderBy('created_at', 'desc')
            ->limit(100)
            ->get();
    }

    public function getWinningPatterns(string $eventType): Collection
    {
        return AiLearningRecord::where('tenant_id', $this->tenant->id)
            ->where('event_type', $eventType)
            ->where('conversion_improvement', '>', 0)
            ->orderBy('conversion_improvement', 'desc')
            ->limit(20)
            ->get();
    }

    public function getLosingPatterns(string $eventType): Collection
    {
        return AiLearningRecord::where('tenant_id', $this->tenant->id)
            ->where('event_type', $eventType)
            ->where('conversion_improvement', '<', 0)
            ->orderBy('conversion_improvement', 'asc')
            ->limit(20)
            ->get();
    }

    public function getLearningMetrics(): array
    {
        $totalRecords = AiLearningRecord::where('tenant_id', $this->tenant->id)->count();

        $winningRecords = AiLearningRecord::where('tenant_id', $this->tenant->id)
            ->where('conversion_improvement', '>', 0)->count();

        $avgImprovement = AiLearningRecord::where('tenant_id', $this->tenant->id)
            ->avg('conversion_improvement');

        return [
            'total_records' => $totalRecords,
            'winning_records' => $winningRecords,
            'win_rate' => $totalRecords > 0 ? ($winningRecords / $totalRecords) * 100 : 0,
            'average_improvement' => $avgImprovement,
        ];
    }

    public function suggestImprovement(string $eventType): ?string
    {
        $winning = $this->getWinningPatterns($eventType)->first();

        if ($winning) {
            return $winning->result_description;
        }

        return null;
    }

    public function shouldLearnFrom(string $eventType, float $confidenceThreshold = 0.5): bool
    {
        $recentRecords = AiLearningRecord::where('tenant_id', $this->tenant->id)
            ->where('event_type', $eventType)
            ->where('created_at', '>', now()->subDays(30))
            ->count();

        return $recentRecords > 5;
    }

    public function getConfidenceScore(string $eventType, string $action): float
    {
        $relevantRecords = AiLearningRecord::where('tenant_id', $this->tenant->id)
            ->where('event_type', $eventType)
            ->where('action_type', 'like', "%{$action}%")
            ->get();

        if ($relevantRecords->isEmpty()) {
            return 0.5;
        }

        $avgImprovement = $relevantRecords->avg('conversion_improvement');

        return max(0, min(1, ($avgImprovement + 50) / 100));
    }

    public function retrainModel(): void
    {
        Log::channel('ai')->info('Retraining AI model', [
            'tenant_id' => $this->tenant->id,
        ]);

        $this->tenant->aiMemoryEntries()
            ->where('category', 'learning_insights')
            ->delete();
    }

    public function exportLearnings(): Collection
    {
        return AiLearningRecord::where('tenant_id', $this->tenant->id)
            ->orderBy('created_at', 'desc')
            ->get();
    }
}
