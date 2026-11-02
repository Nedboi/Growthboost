<?php

namespace App\Models\AI;

use App\Models\Tenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

class ServiceLevelTemplate extends Model
{
    protected $fillable = [
        'business_type',
        'name',
        'description',
        'default_activities',
        'time_triggers',
        'event_triggers',
        'is_active',
    ];

    protected $casts = [
        'default_activities' => 'array',
        'time_triggers' => 'array',
        'event_triggers' => 'array',
        'is_active' => 'boolean',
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

    public function scopeByBusinessType($query, string $businessType)
    {
        return $query->where('business_type', $businessType);
    }

    public function scopeActive($query)
    {
        return $query->where('is_active', true);
    }

    public function getDefaultActivities(): array
    {
        return $this->default_activities ?? [];
    }

    public function getTimeTriggers(): array
    {
        return $this->time_triggers ?? [];
    }

    public function getEventTriggers(): array
    {
        return $this->event_triggers ?? [];
    }
}