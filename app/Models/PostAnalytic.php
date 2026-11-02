<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

class PostAnalytic extends Model
{
    protected $fillable = [
        'tenant_id',
        'content_id',
        'social_post_id',
        'platform',
        'post_external_id',
        'impressions',
        'reach',
        'likes',
        'shares',
        'comments',
        'clicks',
        'clicks_through',
        'spend',
        'analytics_date',
    ];

    protected $casts = [
        'spend' => 'decimal:4',
        'impressions' => 'integer',
        'reach' => 'integer',
        'likes' => 'integer',
        'shares' => 'integer',
        'comments' => 'integer',
        'clicks' => 'integer',
        'clicks_through' => 'integer',
        'analytics_date' => 'datetime',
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

    public function content(): BelongsTo
    {
        return $this->belongsTo(Content::class);
    }

    public function scopeForTenant($query, int $tenantId)
    {
        return $query->where('tenant_id', $tenantId);
    }

    public function scopeForPlatform($query, string $platform)
    {
        return $query->where('platform', $platform);
    }

    public function getEngagementRateAttribute(): float
    {
        return $this->impressions > 0
            ? round((($this->likes + $this->shares + $this->comments) / $this->impressions) * 100, 2)
            : 0;
    }

    public function scopeRecent($query, int $days = 30)
    {
        return $query->where('analytics_date', '>=', now()->subDays($days));
    }
}
