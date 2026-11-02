<?php

namespace App\Jobs;

use App\Models\Tenant;
use App\Models\BusinessProfile;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;

class CollectBasicInfoJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    protected int $maxRetries = 2;
    protected string $queue = 'ai-high';
    protected int $timeout = 45;

    public function __construct(
        public readonly Tenant $tenant,
        public readonly BusinessProfile $profile
    ) {}

    public function handle(): void
    {
        $this->collectBusinessInfo();
        $this->collectBusinessType();
        $this->collectTargetCustomers();
        $this->collectOperatingHours();

        Log::channel('ai')->info('Basic info collected', [
            'tenant_id' => $this->tenant->id,
        ]);
    }

    protected function collectBusinessInfo(): void
    {
        // Collect from Nazmart connector
    }

    protected function collectBusinessType(): void
    {
        // Analyze and categorize business type
        $type = $this->profile->business_type;

        $types = [
            'supermarket' => 'Grocery',
            'pharmacy' => 'Health',
            'restaurant' => 'Food',
            'electronics' => 'Tech',
            'fashion' => 'Retail',
            'services' => 'Service',
        ];

        $this->profile->update([
            'business_category' => $types[$type] ?? 'General',
        ]);
    }

    protected function collectTargetCustomers(): void
    {
        // Analyze customers and products to find target audience
        $profile = $this->profile;

        $profile->update([
            'target_audiences' => $profile->target_audiences ?? ['general', 'adults'],
        ]);
    }

    protected function collectOperatingHours(): void
    {
        // Record operating hours if available
    }
}