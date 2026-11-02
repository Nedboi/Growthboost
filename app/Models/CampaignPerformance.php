<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CampaignPerformance extends Model
{
    use SoftDeletes;

    protected $fillable = [
        'tenant_id',
        'campaign_id',
        'impressions',
        'clicks',
        'ctr',
        'conversions',
        'conversion_rate',
        'cost',
        'roi',
        'engagement_score',
        'platform_performance',
        'measured_at',
    ];

    protected $casts = [
        'impressions' => 'decimal:2',
        'clicks' => 'decimal:2',
        'ctr' => 'decimal:8:4',
        'conversions' => 'decimal:2',
        'conversion_rate' => 'decimal:8:4',
        'cost' => 'decimal:15:2',
        'roi' => 'decimal:8:2',
        'engagement_score' => 'decimal:5:2',
        'platform_performance' => 'array',
        'measured_at' => 'datetime',
    ];

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }

    public function campaign(): BelongsTo
    {
        return $this->belongsTo(JointCampaign::class);
    }

    protected static function booted(): void
    {
        static::creating(function (self $model) {
            $model->uid = \Str::uuid();
        });
    }
}