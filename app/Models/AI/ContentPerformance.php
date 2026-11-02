<?php

namespace App\Models\AI;

use App\Models\Content;
use App\Models\Tenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

class ContentPerformance extends Model
{
    protected $fillable = [
        'tenant_id',
        'content_id',
        'platform',
        'post_id',
        'status',
        'published_at',
        'platform_response',
        'views',
        'likes',
        'comments',
        'shares',
    ];

    protected $casts = [
        'platform_response' => 'array',
        'published_at' => 'datetime',
        'views' => 'integer',
        'likes' => 'integer',
        'comments' => 'integer',
        'shares' => 'integer',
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

    public function content(): BelongsTo
    {
        return $this->belongsTo(Content::class);
    }

    public function scopeForTenant($query, int $tenantId)
    {
        return $query->where('tenant_id', $tenantId);
    }

    public function scopeByPlatform($query, string $platform)
    {
        return $query->where('platform', $platform);
    }

    public function scopePublished($query)
    {
        return $query->where('status', 'published');
    }

    public function updateMetrics(array $metrics): void
    {
        $this->views = $metrics['views'] ?? $this->views;
        $this->likes = $metrics['likes'] ?? $this->likes;
        $this->comments = $metrics['comments'] ?? $this->comments;
        $this->shares = $metrics['shares'] ?? $this->shares;
        $this->save();
    }

    public function getEngagementRate(): float
    {
        if ($this->views === 0) {
            return 0;
        }

        return (($this->likes + $this->comments + $this->shares) / $this->views) * 100;
    }
}