<?php

namespace App\Services\AI;

use App\Models\AI\ServiceLevelActivityLog;
use App\Models\AI\ServiceLevelPlan;
use App\Models\AI\ServiceLevelReport;
use App\Models\AI\ServiceLevelTarget;
use App\Models\AI\TenantSlePreferences;
use App\Models\Tenant;
use Illuminate\Support\Collection;

class ServiceLevelEngine
{
    protected ?ServiceLevelPlan $defaultPlan = null;

    protected ?TenantSlePreferences $preferences = null;

    public function __construct()
    {
        // Lazy-load default plan to avoid DB queries during boot/migrations
    }

    protected function getDefaultPlan(): ServiceLevelPlan
    {
        if ($this->defaultPlan === null) {
            $this->defaultPlan = ServiceLevelPlan::where('slug', 'enterprise')->first()
                ?? ServiceLevelPlan::first();
        }

        return $this->defaultPlan;
    }

    public function monitorTenant(Tenant $tenant): array
    {
        $plan = $this->getTenantPlan($tenant);
        $targets = $this->getTenantTargets($tenant);
        $activities = $this->getTenantActivities($tenant);

        $gapAnalysis = $this->analyzeGaps($tenant, $targets);

        return [
            'tenant_id' => $tenant->id,
            'plan' => $plan->name,
            'targets' => $targets,
            'activities' => $activities,
            'gaps' => $gapAnalysis,
            'recommendations' => $this->generateGapFillingRecommendations($gapAnalysis),
        ];
    }

    public function trackActivity(Tenant $tenant, string $activityType, string $workerType, array $data = []): ServiceLevelActivityLog
    {
        $log = ServiceLevelActivityLog::create([
            'tenant_id' => $tenant->id,
            'activity_type' => $activityType,
            'worker_type' => $workerType,
            'activity_id' => $data['activity_id'] ?? null,
            'scheduled_at' => $data['scheduled_at'] ?? now(),
            'executed_at' => $data['executed_at'] ?? now(),
            'status' => $data['status'] ?? 'completed',
            'retry_count' => $data['retry_count'] ?? 0,
            'approval_required' => $data['approval_required'] ?? false,
            'business_impact' => $data['business_impact'] ?? 0,
            'revenue_influenced' => $data['revenue_influenced'] ?? 0,
        ]);

        $this->updateTargetProgress($tenant, $activityType);

        return $log;
    }

    public function generateMissingTasks(Tenant $tenant): array
    {
        $plan = $this->getTenantPlan($tenant);
        $targets = ServiceLevelTarget::where('tenant_id', $tenant->id)->where('status', '!=', 'completed');
        $generatedTasks = [];

        foreach ($targets as $target) {
            if ($target->isOverdue() || $target->getRemainingCount() > 0) {
                $tasks = $this->generateTasksForTarget($tenant, $target);
                $generatedTasks = array_merge($generatedTasks, $tasks);
            }
        }

        return $generatedTasks;
    }

    public function getTenantPlan(Tenant $tenant): ServiceLevelPlan
    {
        $subscription = $tenant->subscriptions()->running()->first();
        $planSlug = $subscription->plan->slug ?? 'starter';

        return ServiceLevelPlan::bySlug($planSlug)->first() ?? $this->getDefaultPlan();
    }

    protected function getTenantTargets(Tenant $tenant): Collection
    {
        return ServiceLevelTarget::where('tenant_id', $tenant->id)
            ->where('period_end', '>=', now())
            ->get();
    }

    protected function getTenantActivities(Tenant $tenant): Collection
    {
        return ServiceLevelActivityLog::where('tenant_id', $tenant->id)
            ->where('executed_at', '>=', now()->subDays(30))
            ->get();
    }

    protected function analyzeGaps(Tenant $tenant, Collection $targets): array
    {
        $gaps = [];

        foreach ($targets as $target) {
            $remaining = $target->getRemainingCount();
            if ($remaining > 0) {
                $gaps[] = [
                    'activity_type' => $target->activity_type,
                    'remaining_count' => $remaining,
                    'target_count' => $target->target_count,
                    'completion_rate' => $target->getCompletionRate(),
                ];
            }
        }

        return $gaps;
    }

    protected function generateGapFillingRecommendations(array $gaps): array
    {
        $recommendations = [];

        foreach ($gaps as $gap) {
            $recommendations[] = [
                'activity_type' => $gap['activity_type'],
                'action' => 'schedule_additional_'.$gap['activity_type'],
                'count' => $gap['remaining_count'],
                'priority' => $gap['completion_rate'] < 50 ? 'high' : 'medium',
            ];
        }

        return $recommendations;
    }

    protected function generateTasksForTarget(Tenant $tenant, ServiceLevelTarget $target): array
    {
        $tasks = [];
        $remaining = $target->getRemainingCount();

        for ($i = 0; $i < $remaining; $i++) {
            $tasks[] = $this->createTaskForActivity($tenant, $target->activity_type);
        }

        return $tasks;
    }

    protected function createTaskForActivity(Tenant $tenant, string $activityType): array
    {
        $workerType = $this->getWorkerForActivity($activityType);
        $template = $this->getActivityTemplate($activityType);

        return [
            'tenant_id' => $tenant->id,
            'activity_type' => $activityType,
            'worker_type' => $workerType,
            'template' => $template,
            'scheduled_at' => $this->getNextAvailableSlot($tenant),
            'status' => 'pending',
        ];
    }

    protected function getWorkerForActivity(string $activityType): string
    {
        return match ($activityType) {
            'marketing_campaigns' => 'content-worker',
            'seo_articles' => 'seo-worker',
            'social_posts' => 'smo-worker',
            'upsell_campaigns' => 'sales-worker',
            'cross_sell_campaigns' => 'sales-worker',
            'inventory_reviews' => 'analytics-worker',
            'supplier_reviews' => 'analytics-worker',
            'pricing_reviews' => 'analytics-worker',
            'business_reports' => 'reporting-worker',
            'strategy_reviews' => 'recommendation-worker',
            'bi_reports' => 'reporting-worker',
            'dead_stock_reviews' => 'analytics-worker',
            'customer_retention_campaigns' => 'customer-success-worker',
            default => 'content-worker',
        };
    }

    protected function getActivityTemplate(string $activityType): array
    {
        return match ($activityType) {
            'marketing_campaigns' => [
                'type' => 'promotion',
                'intent' => 'promotion',
                'channels' => ['email', 'social'],
            ],
            'seo_articles' => [
                'type' => 'blog',
                'intent' => 'educational',
                'channels' => ['website'],
            ],
            'social_posts' => [
                'type' => 'social',
                'intent' => 'engagement',
                'channels' => ['facebook', 'instagram', 'linkedin'],
            ],
            'upsell_campaigns' => [
                'type' => 'promotion',
                'intent' => 'promotion',
                'channels' => ['email', 'whatsapp'],
            ],
            default => [
                'type' => 'general',
                'intent' => 'engagement',
                'channels' => ['social'],
            ],
        };
    }

    protected function getNextAvailableSlot(Tenant $tenant): \DateTime
    {
        $preferences = $this->getTenantPreferences($tenant);

        if ($preferences && $preferences->canScheduleActivity()) {
            return now()->addHours(1);
        }

        while (! ($preferences && $preferences->canScheduleActivity())) {
            if ($preferences && ! $preferences->isBusinessDay()) {
                return now()->addDay()->setTime(9, 0);
            }

            return now()->addHour();
        }

        return now()->addHours(1);
    }

    public function getTenantPreferences(Tenant $tenant): ?TenantSlePreferences
    {
        return TenantSlePreferences::where('tenant_id', $tenant->id)->first();
    }

    protected function updateTargetProgress(Tenant $tenant, string $activityType): void
    {
        $target = ServiceLevelTarget::where('tenant_id', $tenant->id)
            ->byActivity($activityType)
            ->where('period_end', '>=', now())
            ->first();

        if ($target) {
            $target->markCompleted();
        }
    }

    public function generateMonthlyReport(Tenant $tenant): ServiceLevelReport
    {
        $activities = ServiceLevelActivityLog::where('tenant_id', $tenant->id)
            ->where('executed_at', '>=', now()->subMonth())
            ->get();

        $revenueInfluenced = $activities->sum('revenue_influenced');
        $recommendationsAccepted = ServiceLevelActivityLog::where('tenant_id', $tenant->id)
            ->where('business_impact', '>', 0)
            ->count();

        $report = ServiceLevelReport::create([
            'tenant_id' => $tenant->id,
            'report_date' => now(),
            'marketing_campaigns_completed' => $activities->where('activity_type', 'marketing_campaigns')->count(),
            'seo_articles_completed' => $activities->where('activity_type', 'seo_articles')->count(),
            'social_posts_completed' => $activities->where('activity_type', 'social_posts')->count(),
            'upsell_campaigns_completed' => $activities->where('activity_type', 'upsell_campaigns')->count(),
            'cross_sell_campaigns_completed' => $activities->where('activity_type', 'cross_sell_campaigns')->count(),
            'inventory_reviews_completed' => $activities->where('activity_type', 'inventory_reviews')->count(),
            'supplier_reviews_completed' => $activities->where('activity_type', 'supplier_reviews')->count(),
            'pricing_reviews_completed' => $activities->where('activity_type', 'pricing_reviews')->count(),
            'business_reports_completed' => $activities->where('activity_type', 'business_reports')->count(),
            'revenue_influenced' => $revenueInfluenced,
            'recommendations_accepted' => $recommendationsAccepted,
            'recommendations_rejected' => 0,
            'ai_productivity_score' => $this->calculateProductivityScore($activities),
        ]);

        return $report;
    }

    protected function calculateProductivityScore(Collection $activities): float
    {
        if ($activities->isEmpty()) {
            return 0;
        }

        $completed = $activities->where('status', 'completed')->count();
        $total = $activities->count();

        $completionRate = $total > 0 ? ($completed / $total) * 100 : 0;

        $revenueScore = min(100, $activities->sum('revenue_influenced') / 1000);

        return ($completionRate * 0.7) + ($revenueScore * 0.3);
    }

    public function checkAndFillGaps(Tenant $tenant): void
    {
        $plan = $this->getTenantPlan($tenant);
        $missingActivities = $this->getMissingActivities($tenant, $plan);

        foreach ($missingActivities as $activity) {
            $target = ServiceLevelTarget::where('tenant_id', $tenant->id)
                ->byActivity($activity['type'])
                ->where('period_end', '>=', now())
                ->first();

            if ($target) {
                $events = $this->generateEventsForActivity($tenant, $target, $activity['count']);

                foreach ($events as $eventData) {
                    app(\App\Services\AI\AiOrchestrator::class)->emit(
                        'schedule.daily',
                        $tenant,
                        $eventData
                    );
                }
            }
        }
    }

    protected function getMissingActivities(Tenant $tenant, ServiceLevelPlan $plan): array
    {
        $missing = [];
        $activities = $plan->getActivities();

        foreach ($activities as $type => $target) {
            $completed = ServiceLevelTarget::where('tenant_id', $tenant->id)
                ->byActivity($type)
                ->sum('completed_count');

            $remaining = $target - $completed;
            if ($remaining > 0) {
                $missing[] = [
                    'type' => $type,
                    'count' => $remaining,
                ];
            }
        }

        return $missing;
    }

    protected function generateEventsForActivity(Tenant $tenant, ServiceLevelTarget $target, int $count): array
    {
        $events = [];
        $workerType = $this->getWorkerForActivity($target->activity_type);

        for ($i = 0; $i < $count; $i++) {
            $events[] = [
                'tenant_id' => $tenant->id,
                'worker_type' => $workerType,
                'action' => $target->activity_type,
                'count' => 1,
            ];
        }

        return $events;
    }
}
