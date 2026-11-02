<?php

namespace App\Jobs;

use App\Models\Tenant;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;

class EnqueueOnboardingJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    protected int $maxRetries = 2;
    protected string $queue = 'ai-high';
    protected int $timeout = 60;

    public function __construct(
        public readonly int $tenantId
    ) {}

    public function handle(): void
    {
        $tenant = Tenant::find($this->tenantId);

        if (!$tenant) {
            Log::channel('ai')->error("Tenant not found for onboarding", ['tenant_id' => $this->tenantId]);
            return;
        }

        $profile = $tenant->businessProfiles()->first();

        if (!$profile) {
            Log::channel('ai')->info("No business profile found, skipping onboarding", ['tenant_id' => $this->tenantId]);
            return;
        }

        $this->dispatchOnboardingSteps($tenant, $profile);
    }

    protected function dispatchOnboardingSteps(Tenant $tenant, $profile): void
    {
        $steps = [
            'collect_basic_info' => CollectBasicInfoJob::class,
            'analyze_products' => AnalyzeProductsJob::class,
            'generate_content_strategy' => GenerateContentStrategyJob::class,
            'sync_social_accounts' => SyncSocialAccountsJob::class,
            'setup_ai_preferences' => SetupAiPreferencesJob::class,
            'complete_onboarding' => CompleteOnboardingJob::class,
        ];

        foreach ($steps as $stepName => $jobClass) {
            $jobClass::dispatch($tenant, $profile)
                ->delay(now()->addSeconds(5));
        }

        Log::channel('ai')->info('Onboarding steps dispatched', [
            'tenant_id' => $tenant->id,
            'steps' => array_keys($steps),
        ]);
    }
}