<?php

namespace App\Services\AI;

use App\Models\AiLearningLog;
use App\Models\AiRecommendation;
use App\Models\Tenant;
use Illuminate\Support\Collection;

class AILearningService
{
    protected Tenant $tenant;
    protected array $learningBuffer = [];

    public function __construct(Tenant $tenant)
    {
        $this->tenant = $tenant;
    }

    public function logEvent(string $eventType, array $eventData, string $actionTaken): void
    {
        $this->learningBuffer[] = [
            'event_type' => $eventType,
            'event_data' => $eventData,
            'action_taken' => $actionTaken,
        ];

        if (count($this->learningBuffer) >= 10) {
            $this->flushBuffer();
        }
    }

    public function flushBuffer(): void
    {
        foreach ($this->learningBuffer as $event) {
            AiLearningLog::create([
                'tenant_id' => $this->tenant->id,
                'event_type' => $event['event_type'],
                'event_data' => $event['event_data'],
                'action_taken' => $event['action_taken'],
            ]);
        }

        $this->learningBuffer = [];
    }

    public function recordOptimization(
        string $entityType,
        int $entityId,
        string $optimizationType,
        array $changesMade,
        float $beforeScore,
        float $afterScore,
        ?string $approvedBy = null
    ): void {
        \App\Models\AiOptimizationHistory::create([
            'tenant_id' => $this->tenant->id,
            'entity_type' => $entityType,
            'entity_id' => $entityId,
            'optimization_type' => $optimizationType,
            'changes_made' => $changesMade,
            'before_score' => $beforeScore,
            'after_score' => $afterScore,
            'approved_by' => $approvedBy,
            'approved_at' => $approvedBy ? now() : null,
        ]);
    }

    public function storeRecommendation(AiRecommendation $recommendation): void
    {
        $recommendation->tenant_id = $this->tenant->id;
        $recommendation->save();
    }

    public function getLearnedPreferences(): array
    {
        $preferences = \App\Models\MerchantPreferences::firstOrCreate(
            ['tenant_id' => $this->tenant->id],
            [
                'branding_style' => 'professional',
                'tone_of_voice' => 'friendly',
                'preferred_platforms' => ['instagram', 'facebook'],
                'content_frequency' => 'daily',
                'emoji_preference' => 'moderate',
                'hashtag_preference' => 'relevant',
                'cta_preference' => 'clear',
            ]
        );

        return $preferences->toArray();
    }

    public function updatePreferences(array $preferences): void
    {
        \App\Models\MerchantPreferences::updateOrCreate(
            ['tenant_id' => $this->tenant->id],
            $preferences
        );
    }

    public function getPatternInsights(): Collection
    {
        $patterns = AiLearningLog::where('tenant_id', $this->tenant->id)
            ->groupBy('event_type')
            ->selectRaw('event_type, COUNT(*) as count')
            ->get();

        return $patterns->mapWithKeys(fn ($item) => [$item->event_type => $item->count]);
    }

    public function calculateROIFromOptimizations(): float
    {
        $logs = AiLearningLog::where('tenant_id', $this->tenant->id)
            ->whereNotNull('outcome_score_after')
            ->get();

        if ($logs->isEmpty()) {
            return 0;
        }

        $totalImprovement = $logs->sum(fn ($log) => $log->outcome_score_after - $log->outcome_score_before);

        return $totalImprovement / $logs->count();
    }

    public function recommendOptimizations(): array
    {
        $insights = $this->getPatternInsights();
        $preferences = $this->getLearnedPreferences();

        $recommendations = [];

        if (($insights->get('content_optimization', 0)) < 5) {
            $recommendations[] = 'Analyze and optimize your content strategy';
        }

        if (($insights->get('seo_optimization', 0)) < 3) {
            $recommendations[] = 'Review and improve product SEO';
        }

        return $recommendations;
    }

    public function getTopPerformingFormats(): array
    {
        return AiLearningLog::where('tenant_id', $this->tenant->id)
            ->where('event_type', 'content_optimization')
            ->orderByDesc('outcome_score_after')
            ->limit(5)
            ->get()
            ->map(fn ($log) => [
                'format' => $log->event_data['format'] ?? 'unknown',
                'score' => $log->outcome_score_after,
            ]);
    }

    public function analyzeMerchantBehavior(): array
    {
        $recommendations = AiRecommendation::where('tenant_id', $this->tenant->id)
            ->where('status', 'pending')
            ->count();

        $acceptances = AiRecommendation::where('tenant_id', $this->tenant->id)
            ->where('status', 'accepted')
            ->count();

        $rejections = AiRecommendation::where('tenant_id', $this->tenant->id)
            ->where('status', 'rejected')
            ->count();

        return [
            'pending' => $recommendations,
            'accepted' => $acceptances,
            'rejected' => $rejections,
            'acceptance_rate' => $recommendations > 0 
                ? round(($acceptances / ($acceptances + $rejections)) * 100, 2) 
                : 0,
        ];
    }
}