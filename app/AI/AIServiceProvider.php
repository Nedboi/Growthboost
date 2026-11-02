<?php

namespace App\AI;

use App\AI\Contracts\OrchestratorInterface;
use App\AI\Orchestrator\AIOrchestrator;
use App\AI\Services\EventProcessorService;
use App\AI\Services\ScheduleService;
use Illuminate\Support\ServiceProvider;

class AIServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(OrchestratorInterface::class, function ($app) {
            return new AIOrchestrator();
        });

        $this->app->alias(AIOrchestrator::class, OrchestratorInterface::class);

        $this->app->singleton(EventProcessorService::class, function ($app) {
            return new EventProcessorService($app->make(OrchestratorInterface::class));
        });

        $this->app->singleton(ScheduleService::class, function ($app) {
            return new ScheduleService($app->make(OrchestratorInterface::class));
        });
    }

    public function boot(): void
    {
        $this->publishes([
            __DIR__ . '/../config/ai.php' => config_path('ai.php'),
        ], 'ai-config');

        $this->loadMigrationsFrom(__DIR__ . '/../database/migrations');

        $this->commands([
            Console\GenerateAiContent::class,
            Console\SyncAiWorkers::class,
        ]);
    }
}