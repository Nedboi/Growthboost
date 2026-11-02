<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

class UsageLimit extends Model
{
    protected $fillable = [
        'tenant_id',
        'resource_type',
        'limit_value',
        'used_value',
        'period',
        'period_starts_at',
        'period_ends_at',
    ];

    protected $casts = [
        'limit_value' => 'integer',
        'used_value' => 'integer',
        'period_starts_at' => 'datetime',
        'period_ends_at' => 'datetime',
    ];

    protected static function boot()
    {
        parent::boot();

        static::creating(function (Model $model) {
            $model->uid = Str::uuid();
            if (! $model->period_starts_at) {
                $model->period_starts_at = now();
            }
        });
    }

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }

    public function getRemainingAttribute(): int
    {
        return max(0, $this->limit_value - $this->used_value);
    }

    public function isUnlimited(): bool
    {
        return $this->limit_value <= 0;
    }

    public function hasReachedLimit(): bool
    {
        return ! $this->isUnlimited() && $this->used_value >= $this->limit_value;
    }

    public function scopeForTenant($query, $tenantId)
    {
        return $query->where('tenant_id', $tenantId);
    }

    public function scopeResourceType($query, $type)
    {
        return $query->where('resource_type', $type);
    }
}
