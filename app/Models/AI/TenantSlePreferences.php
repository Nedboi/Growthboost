<?php

namespace App\Models\AI;

use App\Models\Tenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

class TenantSlePreferences extends Model
{
    protected $fillable = [
        'tenant_id',
        'working_hours_start',
        'working_hours_end',
        'business_days',
        'quiet_hours',
        'max_messages_per_day',
        'max_promotions_per_week',
        'preferred_marketing_days',
        'approval_required',
        'business_holidays',
        'campaign_frequency',
        'preferred_ai_activity_level',
    ];

    protected $casts = [
        'working_hours_start' => 'datetime',
        'working_hours_end' => 'datetime',
        'business_days' => 'array',
        'quiet_hours' => 'array',
        'max_messages_per_day' => 'integer',
        'max_promotions_per_week' => 'integer',
        'preferred_marketing_days' => 'array',
        'approval_required' => 'boolean',
        'business_holidays' => 'array',
        'campaign_frequency' => 'integer',
    ];

    protected static function booted()
    {
        static::creating(function (Model $model) {
            $model->uid = Str::uuid();
        });
    }

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }

    public function isWorkingHours(): bool
    {
        $now = now()->format('H:i:s');
        $start = $this->working_hours_start->format('H:i:s');
        $end = $this->working_hours_end->format('H:i:s');

        return $now >= $start && $now <= $end;
    }

    public function isBusinessDay(): bool
    {
        $day = now()->format('l');
        return in_array(strtolower($day), $this->business_days ?? []);
    }

    public function isInQuietHours(): bool
    {
        if (empty($this->quiet_hours)) {
            return false;
        }

        $now = now()->format('H:i');
        foreach ($this->quiet_hours as $quietHour) {
            if ($now >= $quietHour['start'] && $now <= $quietHour['end']) {
                return true;
            }
        }

        return false;
    }

    public function canScheduleActivity(): bool
    {
        return $this->isWorkingHours() && $this->isBusinessDay() && !$this->isInQuietHours();
    }

    public function getMaxActivitiesPerDay(): int
    {
        return $this->max_messages_per_day ?? 5;
    }

    public function getMaxActivitiesPerWeek(): int
    {
        return $this->max_promotions_per_week ?? 2;
    }
}