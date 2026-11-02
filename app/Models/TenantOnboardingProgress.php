<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class TenantOnboardingProgress extends Model
{
    protected $fillable = [
        'tenant_id',
        'current_step',
        'completed_steps',
        'screen_data',
        'started_at',
        'completed_at',
    ];

    protected $casts = [
        'current_step' => 'integer',
        'completed_steps' => 'array',
        'screen_data' => 'array',
        'started_at' => 'datetime',
        'completed_at' => 'datetime',
    ];

    public const STATES = [
        'welcome' => 1,
        'business_type' => 2,
        'business_info' => 3,
        'target_audience' => 4,
        'location' => 5,
        'goals' => 6,
        'brand_personality' => 7,
        'connect_accounts' => 8,
        'whatsapp_setup' => 9,
        'ai_team' => 10,
        'ai_learning' => 11,
        'success' => 12,
    ];

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }

    public function isCompleted(): bool
    {
        return $this->completed_at !== null;
    }

    public function markStepCompleted(int $step, array $data = []): void
    {
        $completedSteps = $this->completed_steps ?? [];
        $completedSteps[$step] = [
            'completed_at' => now(),
            'data' => $data,
        ];

        $this->update([
            'current_step' => $step + 1,
            'completed_steps' => $completedSteps,
        ]);
    }

    public function markCompleted(): void
    {
        $this->update(['completed_at' => now()]);
    }
}