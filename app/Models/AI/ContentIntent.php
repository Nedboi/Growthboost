<?php

namespace App\Models\AI;

use App\Models\Tenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

class ContentIntent extends Model
{
    protected $fillable = [
        'tenant_id',
        'title',
        'description',
        'primary_intent',
        'distribution_targets',
        'target_platforms',
        'target_audience',
        'target_campaign',
        'target_goal',
        'publish_window_start',
        'publish_window_end',
        'expiry_at',
        'requires_approval',
        'status',
    ];

    protected $casts = [
        'distribution_targets' => 'array',
        'target_platforms' => 'array',
        'target_audience' => 'array',
        'target_campaign' => 'array',
        'target_goal' => 'array',
        'publish_window_start' => 'datetime',
        'publish_window_end' => 'datetime',
        'expiry_at' => 'datetime',
        'requires_approval' => 'boolean',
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

    public function scopeForTenant($query, int $tenantId)
    {
        return $query->where('tenant_id', $tenantId);
    }

    public function scopeByIntent($query, string $intent)
    {
        return $query->where('primary_intent', $intent);
    }

    public function scopeByStatus($query, string $status)
    {
        return $query->where('status', $status);
    }

    public function scopeActive($query)
    {
        return $query->where('status', 'active')
            ->where(function ($q) {
                $q->whereNull('expiry_at')
                    ->orWhere('expiry_at', '>', now());
            });
    }

    public function isExpired(): bool
    {
        return $this->expiry_at && $this->expiry_at->isPast();
    }

    public function isInPublishWindow(): bool
    {
        return $this->publish_window_start && $this->publish_window_end
            && now()->between($this->publish_window_start, $this->publish_window_end);
    }

    public function canPublish(): bool
    {
        return $this->status === 'active'
            && !$this->isExpired()
            && !$this->requires_approval;
    }
}