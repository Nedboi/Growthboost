<?php

namespace App\Models\AI;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

/**
 * Customer 360 profile (tenant-scoped).
 *
 * facts        -> OBSERVED data from orders/POS/website
 * preferences  -> CUSTOMER_STATED_PREFERENCE + INFERENCE with confidence
 * predictions  -> PREDICTION (reorder interval, churn risk) — never a fact
 */
class CustomerProfile extends Model
{
    protected $table = 'ai_customer_profiles';

    protected $fillable = [
        'uid',
        'tenant_id',
        'user_id',
        'facts',
        'preferences',
        'predictions',
        'lifetime_value',
        'order_count',
        'avg_order_interval_days',
        'last_order_at',
        'tier',
        'marketing_opt_in',
        'last_contacted_at',
        'last_engaged_at',
    ];

    protected $casts = [
        'facts' => 'array',
        'preferences' => 'array',
        'predictions' => 'array',
        'lifetime_value' => 'decimal:2',
        'order_count' => 'integer',
        'avg_order_interval_days' => 'integer',
        'last_order_at' => 'datetime',
        'marketing_opt_in' => 'boolean',
        'last_contacted_at' => 'datetime',
        'last_engaged_at' => 'datetime',
    ];

    public const TIER_STANDARD = 'standard';
    public const TIER_VIP = 'vip';

    protected static function booted(): void
    {
        static::creating(function (Model $model) {
            $model->uid = (string) Str::uuid();
        });
    }

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(\App\Models\Tenant::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(\App\Models\User::class);
    }

    public function scopeForTenant($query, int $tenantId)
    {
        return $query->where('tenant_id', $tenantId);
    }

    /**
     * Days since last order; null when the customer never ordered.
     */
    public function daysSinceLastOrder(): ?int
    {
        return $this->last_order_at ? (int) round(now()->diffInDays($this->last_order_at, false)) : null;
    }

    /**
     * Is the customer due for reorder based on their own interval?
     */
    public function isReorderDue(): bool
    {
        if (!$this->avg_order_interval_days || !$this->last_order_at) {
            return false;
        }

        return now()->diffInDays($this->last_order_at) >= $this->avg_order_interval_days;
    }
}