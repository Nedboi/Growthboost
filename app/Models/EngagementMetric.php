<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

class EngagementMetric extends Model
{
    protected $fillable = [
        'tenant_id',
        'metric_type',
        'platform',
        'value',
        'metric_date',
        'trend_data',
    ];

    protected $casts = [
        'value' => 'integer',
        'metric_date' => 'date',
        'trend_data' => 'array',
    ];

    protected static function boot()
    {
        parent::boot();

        static::creating(function (Model $model) {
            $model->uid = Str::uuid();
        });
    }

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }

    const TYPE_FOLLOWERS_GROWTH = 'followers_growth';

    const TYPE_ENGAGEMENT_RATE = 'engagement_rate';

    const TYPE_REACH = 'reach';

    const TYPE_IMPRESSIONS = 'impressions';

    public function scopeForTenant($query, int $tenantId)
    {
        return $query->where('tenant_id', $tenantId);
    }

    public function scopeMetricType($query, string $type)
    {
        return $query->where('metric_type', $type);
    }

    public function scopeRecent($query, int $days = 30)
    {
        return $query->where('metric_date', '>=', now()->subDays($days)->toDateString());
    }
}
