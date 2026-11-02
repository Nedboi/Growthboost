<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

class AnalyticsEvent extends Model
{
    protected $fillable = [
        'tenant_id',
        'user_id',
        'event_type',
        'platform',
        'resource_type',
        'resource_id',
        'value',
        'amount',
        'metadata',
        'recorded_at',
    ];

    protected $casts = [
        'value' => 'integer',
        'amount' => 'decimal:4',
        'metadata' => 'array',
        'recorded_at' => 'datetime',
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

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function scopeForTenant($query, int $tenantId)
    {
        return $query->where('tenant_id', $tenantId);
    }

    public function scopeEventType($query, string $type)
    {
        return $query->where('event_type', $type);
    }
}
