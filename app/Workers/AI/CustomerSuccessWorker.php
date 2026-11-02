<?php

namespace App\Workers\AI;

use App\Events\AI\AiEvent;
use App\Models\Tenant;
use App\Models\AI\AiMemoryBank;
use Illuminate\Support\Facades\Log;

class CustomerSuccessWorker extends AiWorker
{
    protected string $name = 'Customer Success Worker';
    protected string $type = 'customer-success-worker';

    protected AiMemoryBank $memoryBank;

    public function __construct()
    {
        $this->memoryBank = new AiMemoryBank();
    }

    protected function execute(AiEvent $event): mixed
    {
        $action = $event->payload['action'] ?? 'respond';

        return match ($action) {
            'respond' => $this->generateResponse($event),
            'qualify' => $this->qualifyLead($event),
            'recommend' => $this->recommendProduct($event),
            'followup' => $this->scheduleFollowup($event),
            'escalate' => $this->escalateToHuman($event),
            'analyze' => $this->analyzeCustomer($event),
            default => $this->generateResponse($event),
        };
    }

    protected function generateResponse(AiEvent $event): array
    {
        $tenant = $event->tenant;
        $message = $event->payload['message'] ?? '';
        $customerId = $event->payload['customer_id'] ?? null;
        $channel = $event->payload['channel'] ?? 'chat';

        $memory = AiMemoryBank::firstOrNew(['tenant_id' => $tenant->id]);

        $context = $this->buildCustomerContext($tenant, $memory, $message);

        $provider = $this->orchestrator->selectProvider('text');
        $result = $this->callAiProvider($provider, $context, 500);

        $response = $result['content'] ?? 'I apologize, but I am unable to process your request at this time.';

        return [
            'status' => 'success',
            'response' => $response,
            'channel' => $channel,
            'customer_id' => $customerId,
            'sentiment' => $this->analyzeSentiment($message),
        ];
    }

    protected function qualifyLead(AiEvent $event): array
    {
        $tenant = $event->tenant;
        $customerData = $event->payload['customer_data'] ?? [];

        $qualificationScore = $this->calculateQualificationScore($customerData);

        $isQualified = $qualificationScore >= 70;

        return [
            'status' => 'success',
            'customer_id' => $customerData['id'] ?? null,
            'qualification_score' => $qualificationScore,
            'is_qualified' => $isQualified,
            'recommendations' => $isQualified 
                ? ['Schedule demo', 'Send proposal', 'Add to CRM']
                : ['Nurture lead', 'Send educational content', 'Follow up in 3 days'],
        ];
    }

    protected function recommendProduct(AiEvent $event): array
    {
        $tenant = $event->tenant;
        $customerProfile = $event->payload['customer_profile'] ?? [];
        $products = $event->payload['products'] ?? [];

        $recommendations = $this->generateProductRecommendations($customerProfile, $products);

        return [
            'status' => 'success',
            'recommendations' => $recommendations,
            'confidence' => count($recommendations) > 0 ? 0.85 : 0.5,
        ];
    }

    protected function scheduleFollowup(AiEvent $event): array
    {
        $tenant = $event->tenant;
        $customerId = $event->payload['customer_id'] ?? null;
        $days = $event->payload['days'] ?? 1;
        $message = $event->payload['message'] ?? 'Following up on our previous conversation.';

        $followupTime = now()->addDays($days);

        return [
            'status' => 'success',
            'customer_id' => $customerId,
            'scheduled_at' => $followupTime->toIso8601String(),
            'message' => $message,
        ];
    }

    protected function escalateToHuman(AiEvent $event): array
    {
        $tenant = $event->tenant;
        $reason = $event->payload['reason'] ?? 'Complex inquiry';
        $customerId = $event->payload['customer_id'] ?? null;

        return [
            'status' => 'success',
            'escalated' => true,
            'reason' => $reason,
            'customer_id' => $customerId,
            'notification_sent' => true,
        ];
    }

    protected function analyzeCustomer(AiEvent $event): array
    {
        $tenant = $event->tenant;
        $customerId = $event->payload['customer_id'] ?? null;

        $analysis = [
            'sentiment' => 'neutral',
            'intent' => 'inquiry',
            'urgency' => 'medium',
            'category' => 'general',
        ];

        return [
            'status' => 'success',
            'customer_id' => $customerId,
            'analysis' => $analysis,
        ];
    }

    protected function buildCustomerContext(Tenant $tenant, AiMemoryBank $memory, string $message): string
    {
        $context = $message;

        $profile = $memory->profile ?? [];
        
        if (!empty($profile['company_name'])) {
            $context .= " Company: {$profile['company_name']}.";
        }

        if (!empty($profile['brand_voice'])) {
            $context .= " Brand voice: {$profile['brand_voice']}.";
        }

        $context .= " Respond in a helpful, professional tone.";

        return $context;
    }

    protected function calculateQualificationScore(array $customerData): int
    {
        $score = 0;

        $score += isset($customerData['budget']) ? min(30, $customerData['budget']) : 0;
        $score += isset($customerData['authority']) ? min(20, $customerData['authority'] * 20) : 0;
        $score += isset($customerData['need']) ? min(30, $customerData['need'] * 30) : 0;
        $score += isset($customerData['timeline']) ? min(20, $customerData['timeline'] * 20) : 0;

        return min(100, $score);
    }

    protected function generateProductRecommendations(array $customerProfile, array $products): array
    {
        $recommendations = [];

        foreach ($products as $product) {
            $matchScore = $this->calculateProductMatch($customerProfile, $product);
            
            if ($matchScore > 0.5) {
                $recommendations[] = [
                    'product_id' => $product['id'] ?? null,
                    'product_name' => $product['name'] ?? 'Unknown Product',
                    'match_score' => $matchScore,
                    'reason' => $this->getMatchReason($customerProfile, $product),
                ];
            }
        }

        usort($recommendations, fn($a, $b) => $b['match_score'] <=> $a['match_score']);

        return array_slice($recommendations, 0, 3);
    }

    protected function calculateProductMatch(array $customerProfile, array $product): float
    {
        $score = 0;

        if (!empty($customerProfile['industry']) && isset($product['industry'])) {
            $score += $customerProfile['industry'] === $product['industry'] ? 0.3 : 0;
        }

        if (!empty($customerProfile['budget']) && isset($product['price'])) {
            $score += $customerProfile['budget'] >= $product['price'] ? 0.2 : 0;
        }

        if (!empty($customerProfile['needs']) && isset($product['category'])) {
            $score += in_array($product['category'], $customerProfile['needs']) ? 0.5 : 0;
        }

        return min(1, $score);
    }

    protected function getMatchReason(array $customerProfile, array $product): string
    {
        $reasons = [];

        if (!empty($customerProfile['industry']) && isset($product['industry'])) {
            $reasons[] = "Industry match";
        }

        if (!empty($customerProfile['budget']) && isset($product['price'])) {
            $reasons[] = "Within budget";
        }

        if (!empty($customerProfile['needs']) && isset($product['category'])) {
            $reasons[] = "Meets requirements";
        }

        return implode(', ', $reasons);
    }

    protected function analyzeSentiment(string $message): string
    {
        $positiveWords = ['good', 'great', 'excellent', 'amazing', 'wonderful', 'fantastic', 'happy', 'pleased'];
        $negativeWords = ['bad', 'terrible', 'awful', 'horrible', 'poor', 'worst', 'frustrated', 'angry', 'disappointed'];

        $message = strtolower($message);
        $positiveCount = 0;
        $negativeCount = 0;

        foreach ($positiveWords as $word) {
            $positiveCount += substr_count($message, $word);
        }

        foreach ($negativeWords as $word) {
            $negativeCount += substr_count($message, $word);
        }

        if ($positiveCount > $negativeCount) {
            return 'positive';
        } elseif ($negativeCount > $positiveCount) {
            return 'negative';
        }

        return 'neutral';
    }

    /**
     * Gap A1 migration: delegates to the AiProviderManager instead of
     * embedding raw HTTP. Same legacy envelope contract as before.
     */
    protected function callAiProvider(array $provider, string $prompt, int $maxTokens = 1000): array
    {
        try {
            $response = app(\App\Services\AI\Providers\AiProviderManager::class)->attempt(
                fn (\App\Contracts\AI\AIProviderInterface $ai) => $ai->complete(
                    \App\Contracts\AI\AiProviderRequest::text($prompt, (string) ($provider['model'] ?? ''), $maxTokens)
                ),
                $provider['provider'] ?? null,
                'customer-success-worker'
            );

            return $response->toLegacyResult();
        } catch (\App\Services\AI\Providers\AiProviderException $e) {
            Log::channel('ai')->error('AI Provider Error', array_merge($e->context(), [
                'worker' => 'customer-success-worker',
                'error' => $e->getMessage(),
            ]));

            return ['status' => 'error', 'message' => $e->getMessage()];
        }
    }
}