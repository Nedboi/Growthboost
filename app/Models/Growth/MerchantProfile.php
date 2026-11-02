<?php

namespace App\Models\Growth;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

class MerchantProfile extends Model
{
    protected $fillable = [
        'tenant_id',
        'store_category',
        'audience',
        'target_location',
        'average_product_price',
        'followers',
        'industries',
        'business_goals',
        'ai_score',
        'trust_score',
        'collaboration_history',
        'campaign_experience',
        'content_strategy',
        'audience_overlap',
        'competitor_analysis',
        'last_updated_at',
    ];

    protected $casts = [
        'audience' => 'array',
        'target_location' => 'array',
        'average_product_price' => 'decimal:2',
        'followers' => 'integer',
        'industries' => 'array',
        'business_goals' => 'array',
        'ai_score' => 'decimal:2',
        'trust_score' => 'decimal:2',
        'collaboration_history' => 'array',
        'campaign_experience' => 'array',
        'content_strategy' => 'array',
        'audience_overlap' => 'array',
        'competitor_analysis' => 'array',
        'last_updated_at' => 'datetime',
    ];

    protected static function booted(): void
    {
        static::creating(function (Model $model) {
            $model->uid = Str::uuid();
        });

        static::updating(function (Model $model) {
            $model->last_updated_at = now();
        });
    }

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(\App\Models\Tenant::class, 'tenant_id');
    }

    public function scopeByIndustry($query, string $industry)
    {
        return $query->where('industries', 'like', "%{$industry}%");
    }

    public function scopeByLocation($query, ?string $country, ?string $state = null)
    {
        $query->where('target_location', 'like', "%{$country}%");
        if ($state) {
            $query->where('target_location', 'like', "%{$state}%");
        }

        return $query;
    }

    public function scopeByCategory($query, string $category)
    {
        return $query->where('store_category', $category);
    }

    public function scopeHighGrowth($query)
    {
        return $query->where('ai_score', '>=', 75);
    }

    public function scopeByFollowers($query, int $minFollowers)
    {
        return $query->where('followers', '>=', $minFollowers);
    }

    public function isHighGrowth(): bool
    {
        return $this->ai_score >= 75;
    }

    public function hasTrustScore(): bool
    {
        return $this->trust_score > 0;
    }

    public function scoreInPercent(): float
    {
        return min(100, ($this->ai_score + $this->trust_score) / 2);
    }

    public function getPrimaryAudience(): ?string
    {
        return $this->audience[0] ?? null;
    }

    public function getPrimaryLocation(): ?string
    {
        return $this->target_location['country'] ?? null;
    }
}
