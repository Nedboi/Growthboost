<?php

namespace App\Workers\AI;

use App\Events\AI\AiEvent;
use App\Models\Tenant;
use App\Models\AI\AiMemoryBank;
use App\Models\AI\AiExecutionLog;
use App\Models\AI\AiRecommendation;
use Illuminate\Support\Facades\Log;

class LearningAiWorker extends AiWorker
{
    protected string $name = 'Learning AI Worker';
    protected string $type = 'learning-worker';

    protected AiMemoryBank $memoryBank;

    public function __construct()
    {
        $this->memoryBank = new AiMemoryBank();
    }

    protected function execute(AiEvent $event): mixed
    {
        $action = $event->payload['action'] ?? 'learn';

        return match ($action) {
            'learn' => $this->learnFromInteraction($event),
            'analyze' => $this->analyzePatterns($event),
            'update-profile' => $this->updateCustomerProfile($event),
            'improve-recommendations' => $this->improveRecommendations($event),
            'detect-anomalies' => $this->detectAnomalies($event),
            default => $this->learnFromInteraction($event),
        };
    }

    protected function learnFromInteraction(AiEvent $event): array
    {
        $tenant = $event->tenant;
        $interactionType = $event->payload['interaction_type'] ?? 'general';
        $interactionData = $event->payload['data'] ?? [];

        $memory = AiMemoryBank::firstOrNew(['tenant_id' => $tenant->id]);

        $learningEntry = [
            'type' => $interactionType,
            'timestamp' => now()->toIso8601String(),
            'data' => $interactionData,
        ];

        $existing = $memory->data['learning_history'] ?? [];
        $existing[] = $learningEntry;
        
        $memory->data['learning_history'] = array_slice($existing, -1000);
        $memory->save();

        return [
            'status' => 'success',
            'learned_interactions' => count($existing),
            'interaction_type' => $interactionType,
        ];
    }

    protected function analyzePatterns(AiEvent $event): array
    {
        $tenant = $event->tenant;
        $memory = AiMemoryBank::firstOrNew(['tenant_id' => $tenant->id]);
        $history = $memory->data['learning_history'] ?? [];

        $patterns = $this->identifyPatterns($history);

        return [
            'status' => 'success',
            'patterns' => $patterns,
            'history_count' => count($history),
        ];
    }

    protected function updateCustomerProfile(AiEvent $event): array
    {
        $tenant = $event->tenant;
        $customerId = $event->payload['customer_id'] ?? null;
        $profileUpdates = $event->payload['updates'] ?? [];

        if (!$customerId) {
            return ['status' => 'error', 'message' => 'Customer ID required'];
        }

        $memory = AiMemoryBank::firstOrNew(['tenant_id' => $tenant->id]);
        $profiles = $memory->data['customer_profiles'] ?? [];
        
        if (!isset($profiles[$customerId])) {
            $profiles[$customerId] = [];
        }

        foreach ($profileUpdates as $key => $value) {
            $profiles[$customerId][$key] = $value;
        }

        $memory->data['customer_profiles'] = $profiles;
        $memory->save();

        return [
            'status' => 'success',
            'customer_id' => $customerId,
            'updated_fields' => array_keys($profileUpdates),
        ];
    }

    protected function improveRecommendations(AiEvent $event): array
    {
        $tenant = $event->tenant;
        $recommendations = AiRecommendation::where('tenant_id', $tenant->id)
            ->where('status', 'applied')
            ->get();

        $improvements = 0;
        foreach ($recommendations as $recommendation) {
            $this->updateRecommendationModel($recommendation);
            $improvements++;
        }

        return [
            'status' => 'success',
            'improved_recommendations' => $improvements,
        ];
    }

    protected function detectAnomalies(AiEvent $event): array
    {
        $tenant = $event->tenant;
        $memory = AiMemoryBank::firstOrNew(['tenant_id' => $tenant->id]);
        $history = $memory->data['learning_history'] ?? [];

        $anomalies = $this->findAnomalies($history);

        return [
            'status' => 'success',
            'anomalies' => $anomalies,
            'checked_interactions' => count($history),
        ];
    }

    protected function identifyPatterns(array $history): array
    {
        $patterns = [
            'peak_hours' => [],
            'popular_categories' => [],
            'preferred_channels' => [],
            'engagement_patterns' => [],
        ];

        $hours = array_fill(0, 24, 0);
        foreach ($history as $entry) {
            $timestamp = $entry['timestamp'] ?? null;
            if ($timestamp) {
                $hour = (new \DateTime($timestamp))->format('H');
                $hours[(int)$hour]++;
            }
        }

        arsort($hours);
        $patterns['peak_hours'] = array_slice(array_keys($hours), 0, 5);

        return $patterns;
    }

    protected function findAnomalies(array $history): array
    {
        $anomalies = [];
        $previousDay = null;

        foreach ($history as $entry) {
            if ($previousDay && $entry['timestamp'] !== $previousDay) {
                $anomalies[] = [
                    'type' => 'pattern_change',
                    'from' => $previousDay,
                    'to' => $entry['timestamp'],
                ];
            }
            $previousDay = $entry['timestamp'];
        }

        return $anomalies;
    }

    protected function updateRecommendationModel(AiRecommendation $recommendation): void
    {
        $memory = AiMemoryBank::firstOrNew(['tenant_id' => $recommendation->tenant_id]);
        
        $insights = $memory->data['recommendation_insights'] ?? [];
        $insights[] = [
            'recommendation_id' => $recommendation->id,
            'type' => $recommendation->type,
            'applied_at' => $recommendation->applied_at,
            'confidence' => $recommendation->confidence,
        ];

        $memory->data['recommendation_insights'] = array_slice($insights, -100);
        $memory->save();
    }
}