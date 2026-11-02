<?php

namespace App\Models\AI;

use App\Models\Tenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Support\Str;

class AiPerformanceMetric extends Model
{
    use HasFactory;

    protected $fillable = [
        'tenant_id',
        'metric_type',
        'period_start',
        'period_end',
        'value_before',
        'value_after',
        'improvement_percentage',
        'ctr_before',
        'ctr_after',
        'engagement_before',
        'engagement_after',
        'revenue_before',
        'revenue_after',
    ];

    protected $casts = [
        'period_start' => 'datetime',
        'period_end' => 'datetime',
        'value_before' => 'array',
        'value_after' => 'array',
        'improvement_percentage' => 'decimal:8:2',
        'ctr_before' => 'decimal:8:4',
        'ctr_after' => 'decimal:8:4',
        'engagement_before' => 'decimal:8:4',
        'engagement_after' => 'decimal:8:4',
        'revenue_before' => 'decimal:12:2',
        'revenue_after' => 'decimal:12:2',
    ];

    protected static function booted()
    {
        static::creating(function (Model $model) {
            $model->uid = Str::uuid();
        });
    }

    const METRIC_SEO_SCORE = 'seo_score';
    const METRIC_ENGAGEMENT = 'engagement';
    const METRIC_CONVERSION = 'conversion';
    const METRIC_REVENUE = 'revenue';
    const METRIC_AOV = 'average_order_value';
    const METRIC_CTR = 'click_through_rate';
    const METRIC_RETENTION = 'retention';

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }

    public function scopeForTenant($query, int $tenantId)
    {
        return $query->where('tenant_id', $tenantId);
    }

    public function scopeByMetricType($query, string $type)
    {
        return $query->where('metric_type', $type);
    }

    public function calculateImprovement(): float
    {
        if ($this->value_before == 0) {
            return $this->value_after > 0 ? 100 : 0;
        }

        return (($this->value_after - $this->value_before) / $this->value_before) * 100;
    }
}