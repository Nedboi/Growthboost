<?php

namespace App\Services\AI;

use App\Events\AI\ContentScheduled;
use App\Models\Tenant;
use App\Models\AI\ScheduledContent;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;

class AiScheduler
{
    protected array $scheduledTasks = [];

    public function __construct()
    {
        $this->registerDefaultTasks();
    }

    protected function registerDefaultTasks(): void
    {
        $this->scheduledTasks = [
            'daily' => [
                'seo-audits' => [
                    'description' => 'Daily SEO audits for connected websites',
                    'command' => 'seo:audit',
                    'time' => '02:00',
                ],
                'website-health' => [
                    'description' => 'Daily website health checks',
                    'command' => 'website:health-check',
                    'time' => '03:00',
                ],
                'competitor-scans' => [
                    'description' => 'Daily competitor scans',
                    'command' => 'competitor:scan',
                    'time' => '04:00',
                ],
                'content-generation' => [
                    'description' => 'Daily content generation',
                    'command' => 'content:generate',
                    'time' => '05:00',
                ],
                'social-scheduling' => [
                    'description' => 'Daily social scheduling',
                    'command' => 'social:schedule',
                    'time' => '06:00',
                ],
                'analytics-review' => [
                    'description' => 'Daily analytics review',
                    'command' => 'analytics:review',
                    'time' => '07:00',
                ],
                'google-business-optimization' => [
                    'description' => 'Daily Google Business optimization',
                    'command' => 'google-business:optimize',
                    'time' => '08:00',
                ],
                'review-monitoring' => [
                    'description' => 'Daily review monitoring',
                    'command' => 'reviews:monitor',
                    'time' => '09:00',
                ],
            ],
            'weekly' => [
                'growth-report' => [
                    'description' => 'Weekly growth report',
                    'command' => 'growth:report',
                    'day' => 'Monday',
                    'time' => '10:00',
                ],
                'seo-report' => [
                    'description' => 'Weekly SEO report',
                    'command' => 'seo:report',
                    'day' => 'Tuesday',
                    'time' => '10:00',
                ],
                'smo-report' => [
                    'description' => 'Weekly SMO report',
                    'command' => 'smo:report',
                    'day' => 'Wednesday',
                    'time' => '10:00',
                ],
                'campaign-recommendations' => [
                    'description' => 'Weekly campaign recommendations',
                    'command' => 'campaign:recommend',
                    'day' => 'Thursday',
                    'time' => '10:00',
                ],
            ],
            'monthly' => [
                'executive-report' => [
                    'description' => 'Monthly executive report',
                    'command' => 'report:executive',
                    'date' => 1,
                    'time' => '11:00',
                ],
                'marketing-roadmap' => [
                    'description' => 'Monthly marketing roadmap',
                    'command' => 'marketing:roadmap',
                    'date' => 5,
                    'time' => '11:00',
                ],
                'content-calendar' => [
                    'description' => 'Monthly content calendar',
                    'command' => 'content:calendar',
                    'date' => 10,
                    'time' => '11:00',
                ],
                'growth-strategy' => [
                    'description' => 'Monthly growth strategy',
                    'command' => 'growth:strategy',
                    'date' => 15,
                    'time' => '11:00',
                ],
            ],
        ];
    }

    public function scheduleTask(string $taskName, array $config): void
    {
        $this->scheduledTasks[$config['frequency']][$taskName] = $config;
    }

    public function unscheduleTask(string $taskName): void
    {
        foreach ($this->scheduledTasks as $frequency => $tasks) {
            unset($this->scheduledTasks[$frequency][$taskName]);
        }
    }

    public function getScheduledTasks(): array
    {
        return $this->scheduledTasks;
    }

    public function getDueTasks(): array
    {
        $dueTasks = [];
        $now = now();

        foreach ($this->scheduledTasks['daily'] as $taskName => $config) {
            $taskTime = \Carbon\Carbon::parse($config['time']);
            
            if ($now->hour === $taskTime->hour && $now->minute === $taskTime->minute) {
                $dueTasks[] = [
                    'name' => $taskName,
                    'frequency' => 'daily',
                    'command' => $config['command'],
                    'description' => $config['description'],
                ];
            }
        }

        $dayOfWeek = $now->format('l');
        foreach ($this->scheduledTasks['weekly'] as $taskName => $config) {
            $taskTime = \Carbon\Carbon::parse($config['time']);
            
            if ($dayOfWeek === $config['day'] && $now->hour === $taskTime->hour && $now->minute === $taskTime->minute) {
                $dueTasks[] = [
                    'name' => $taskName,
                    'frequency' => 'weekly',
                    'command' => $config['command'],
                    'description' => $config['description'],
                ];
            }
        }

        foreach ($this->scheduledTasks['monthly'] as $taskName => $config) {
            $taskTime = \Carbon\Carbon::parse($config['time']);
            
            if ($now->day === $config['date'] && $now->hour === $taskTime->hour && $now->minute === $taskTime->minute) {
                $dueTasks[] = [
                    'name' => $taskName,
                    'frequency' => 'monthly',
                    'command' => $config['command'],
                    'description' => $config['description'],
                ];
            }
        }

        return $dueTasks;
    }

    public function scheduleNextRun(string $taskName, string $frequency): \DateTime
    {
        $config = $this->scheduledTasks[$frequency][$taskName] ?? null;
        
        if (!$config) {
            return new \DateTime();
        }

        $nextRun = \Carbon\Carbon::parse($config['time']);

        switch ($frequency) {
            case 'daily':
                $nextRun->addDay();
                break;
            case 'weekly':
                $nextRun->next($config['day']);
                break;
            case 'monthly':
                $nextRun->addMonth();
                break;
        }

        return $nextRun->toDateTime();
    }

    public function runTask(string $taskName, string $frequency, array $options = []): bool
    {
        $config = $this->scheduledTasks[$frequency][$taskName] ?? null;
        
        if (!$config) {
            Log::channel('ai')->error("Task not found", ['task' => $taskName, 'frequency' => $frequency]);
            return false;
        }

        $command = $config['command'];

        if (isset($options['tenant_id'])) {
            $command .= " --tenant={$options['tenant_id']}";
        }

        if (isset($options['format'])) {
            $command .= " --format={$options['format']}";
        }

        Log::channel('ai')->info("Running scheduled task", [
            'task' => $taskName,
            'frequency' => $frequency,
            'command' => $command,
        ]);

        $exitCode = 0;
        Artisan::call($command, [], $exitCode);

        return $exitCode === 0;
    }

    public function scheduleContentForTenant(Tenant $tenant, array $contentItems): void
    {
        foreach ($contentItems as $item) {
            if (!isset($item['platform']) || !isset($item['content_id'])) {
                continue;
            }

            $scheduledAt = $item['scheduled_at'] ?? now()->addHour();

            ScheduledContent::create([
                'tenant_id' => $tenant->id,
                'content_id' => $item['content_id'],
                'platform' => $item['platform'],
                'scheduled_at' => is_string($scheduledAt) ? \DateTime::createFromFormat('Y-m-d H:i:s', $scheduledAt) : $scheduledAt,
                'status' => 'scheduled',
            ]);
        }
    }

    public function getNextRunTime(string $taskName, string $frequency): ?\DateTime
    {
        $config = $this->scheduledTasks[$frequency][$taskName] ?? null;
        
        if (!$config) {
            return null;
        }

        $nextRun = \Carbon\Carbon::parse($config['time']);

        switch ($frequency) {
            case 'daily':
                if ($nextRun->isPast()) {
                    $nextRun->addDay();
                }
                break;
            case 'weekly':
                $nextRun->next($config['day']);
                break;
            case 'monthly':
                if ($nextRun->isPast()) {
                    $nextRun->addMonth();
                }
                break;
        }

        return $nextRun->toDateTime();
    }

    public function getTasksDueForTenant(Tenant $tenant): array
    {
        $tenantPlan = $tenant->getCurrentPlanAttribute();
        $tasks = [];

        if (!$tenantPlan) {
            return $tasks;
        }

        $features = $tenantPlan->features ?? [];

        if (!($features['skip_seo_audits'] ?? false)) {
            $tasks[] = [
                'name' => 'seo-audits',
                'frequency' => 'daily',
                'command' => 'seo:audit',
            ];
        }

        if (!($features['skip_analytics_review'] ?? false)) {
            $tasks[] = [
                'name' => 'analytics-review',
                'frequency' => 'daily',
                'command' => 'analytics:review',
            ];
        }

        return $tasks;
    }
}