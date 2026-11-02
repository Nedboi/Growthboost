<?php

namespace App\Services\AI;

use App\Models\Tenant;
use Illuminate\Support\Collection;
use Carbon\Carbon;

class AIPlanner
{
    protected AIMemoryBank $memoryBank;
    protected AIEventBus $eventBus;

    public function __construct()
    {
        $this->memoryBank = new AIMemoryBank();
        $this->eventBus = new AIEventBus();
    }

    public function planForTenant(Tenant $tenant, string $horizon = 'weekly'): Collection
    {
        $this->memoryBank->setTenant($tenant);
        
        $currentDate = Carbon::now();
        $plan = collect();
        
        $plan = $this->memoryBank->get('growth_plan_' . $horizon) ?? collect();
        
        if ($plan->isEmpty()) {
            $plan = $this->generatePlan($tenant, $horizon);
            $this->memoryBank->set("growth_plan_{$horizon}", $plan);
        }

        return $plan;
    }

    protected function generatePlan(Tenant $tenant, string $horizon): Collection
    {
        $this->memoryBank->setTenant($tenant);
        
        return match($horizon) {
            'daily' => $this->generateDailyPlan($tenant),
            'weekly' => $this->generateWeeklyPlan($tenant),
            'monthly' => $this->generateMonthlyPlan($tenant),
            'quarterly' => $this->generateQuarterlyPlan($tenant),
            default => $this->generateWeeklyPlan($tenant),
        };
    }

    protected function generateDailyPlan(Tenant $tenant): Collection
    {
        $tasks = collect([
            '08:00' => 'seo_audit',
            '09:00' => 'competitor_scan',
            '10:00' => 'content_optimization',
            '11:00' => 'hashtag_refresh',
            '12:00' => 'analytics_review',
            '13:00' => 'seo_optimization',
            '14:00' => 'smo_optimization',
            '15:00' => 'backlink_opportunities',
            '16:00' => 'campaign_adjustments',
            '17:00' => 'social_scheduling',
        ]);

        return $this->assignDates($tasks, today());
    }

    protected function generateWeeklyPlan(Tenant $tenant): Collection
    {
        $tasks = collect([
            'monday' => ['03:00' => 'content_calendar_generation'],
            'tuesday' => ['03:00' => 'blog_generation'],
            'wednesday' => ['03:00' => 'competitor_analysis'],
            'thursday' => ['03:00' => 'seo_audit_detailed'],
            'friday' => ['03:00' => 'performance_review'],
            'saturday' => ['10:00' => 'content_optimization'],
            'sunday' => ['10:00' => 'planning_next_week'],
        ]);

        return $this->assignWeeklyDates($tasks);
    }

    protected function generateMonthlyPlan(Tenant $tenant): Collection
    {
        $tasks = collect([
            '1st' => 'growth_report_generation',
            '8th' => 'strategy_review',
            '15th' => 'competitor_deep_dive',
            '22nd' => 'content_strategy_refresh',
            '29th' => 'monthly_performance_analysis',
        ]);

        return $this->assignMonthlyDates($tasks);
    }

    protected function generateQuarterlyPlan(Tenant $tenant): Collection
    {
        $tasks = collect([
            'q1' => ['jan' => 'annual_seo_audit', 'feb' => 'content_strategy', 'mar' => 'campaign_planning'],
            'q2' => ['apr' => 'competitor_analysis', 'may' => 'product_launch_planning', 'jun' => 'summer_campaign'],
            'q3' => ['jul' => 'back_to_school_campaign', 'aug' => 'content_refresh', 'sep' => 'q3_performance_review'],
            'q4' => ['oct' => 'holiday_prep', 'nov' => 'black_friday_planning', 'dec' => 'year_end_analysis'],
        ]);

        return $tasks;
    }

    protected function assignDates(Collection $tasks, Carbon $startDate): Collection
    {
        $scheduled = collect();
        
        foreach ($tasks as $time => $task) {
            $scheduled->push([
                'task' => $task,
                'scheduled_at' => $startDate->copy()->setTimeFromTimeString($time)->toDateTimeString(),
                'status' => 'pending',
                'priority' => $this->getPriority($task),
            ]);
        }

        return $scheduled->sortBy('scheduled_at');
    }

    protected function assignWeeklyDates(Collection $tasks): Collection
    {
        $scheduled = collect();
        $today = Carbon::now();
        
        foreach ($tasks as $day => $dayTasks) {
            $nextDay = $today->copy()->next($day);
            
            foreach ($dayTasks as $time => $task) {
                $scheduled->push([
                    'task' => $task,
                    'scheduled_at' => $nextDay->copy()->setTimeFromTimeString($time)->toDateTimeString(),
                    'status' => 'pending',
                    'priority' => $this->getPriority($task),
                ]);
            }
        }

        return $scheduled->sortBy('scheduled_at');
    }

    protected function assignMonthlyDates(Collection $tasks): Collection
    {
        $scheduled = collect();
        $today = Carbon::now();
        
        foreach ($tasks as $day => $task) {
            $date = $today->copy()->day($day);
            
            $scheduled->push([
                'task' => $task,
                'scheduled_at' => $date->setTime(3, 0)->toDateTimeString(),
                'status' => 'pending',
                'priority' => $this->getPriority($task),
            ]);
        }

        return $scheduled->sortBy('scheduled_at');
    }

    protected function getPriority(string $task): int
    {
        $critical = ['seo_audit', 'content_generation', 'social_scheduling', 'growth_report_generation'];
        $high = ['competitor_analysis', 'analytics_review', 'campaign_planning'];
        $medium = ['content_optimization', 'hashtag_refresh', 'seo_optimization'];
        $low = ['planning_next_week', 'strategy_review'];
        
        if (in_array($task, $critical)) return 1;
        if (in_array($task, $high)) return 2;
        if (in_array($task, $medium)) return 3;
        return 4;
    }

    public function adjustPlan(Tenant $tenant, string $task, string $reason): void
    {
        $this->memoryBank->setTenant($tenant);
        
        $adjustments = $this->memoryBank->get('plan_adjustments', []);
        
        $adjustments[] = [
            'task' => $task,
            'reason' => $reason,
            'timestamp' => now()->toDateTimeString(),
        ];

        $this->memoryBank->set('plan_adjustments', array_slice($adjustments, -50));
    }

    public function getMissedTasks(Tenant $tenant): Collection
    {
        return \App\Models\ContentCalendar::where('tenant_id', $tenant->id)
            ->where('scheduled_at', '<', now())
            ->where('status', 'pending')
            ->orderBy('scheduled_at')
            ->get();
    }

    public function rescheduleMissedTasks(Tenant $tenant): Collection
    {
        $missed = $this->getMissedTasks($tenant);
        
        foreach ($missed as $task) {
            $newDate = now()->addMinutes(30);
            
            $task->update([
                'scheduled_at' => $newDate,
                'status' => 'pending',
            ]);
        }

        return $missed;
    }
}