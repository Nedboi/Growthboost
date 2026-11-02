<?php

namespace App\Models\Growth;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

class MerchantMatch extends Model
{
    protected $fillable = [
        'tenant_one',
        'tenant_two',
        'match_score',
        'reason',
        'generated_by_ai',
        'matching_factors',
        'suggested_campaign',
        'status',
        'processed_at',
    ];

    protected $casts = [
        'match_score' => 'decimal:2',
        'matching_factors' => 'array',
        'suggested_campaign' => 'array',
        'processed_at' => 'datetime',
    ];

    const STATUS_PENDING = 'pending';
    const STATUS_ACCEPTED = 'accepted';
    const STATUS_DECLINED = 'declined';
    const STATUS_EXPIRED = 'expired';

    protected static function booted(): void
    {
        static::creating(function (Model $model) {
            $model->uid = Str::uuid();
        });
    }

    public function tenantOne(): BelongsTo
    {
        return $this->belongsTo(\App\Models\Tenant::class, 'tenant_one');
    }

    public function tenantTwo(): BelongsTo
    {
        return $this->belongsTo(\App\Models\Tenant::class, 'tenant_two');
    }

    public function scopeByScore($query, float $minScore)
    {
        return $query->where('match_score', '>=', $minScore);
    }

    public function scopeByStatus($query, string $status)
    {
        return $query->where('status', $status);
    }

    public function scopeForTenant($query, int $tenantId)
    {
        return $query->where('tenant_one', $tenantId)
            ->orWhere('tenant_two', $tenantId);
    }

    public function isHighMatch(): bool
    {
        return $this->match_score >= 80;
    }

    public function isMediumMatch(): bool
    {
        return $this->match_score >= 50 && $this->match_score < 80;
    }

    public function isLowMatch(): bool
    {
        return $this->match_score < 50;
    }

    public function accept(): void
    {
        $this->update([
            'status' => self::STATUS_ACCEPTED,
            'processed_at' => now(),
        ]);
    }

    public function decline(): void
    {
        $this->update([
            'status' => self::STATUS_DECLINED,
            'processed_at' => now(),
        ]);
    }

    public function getOtherTenantId(int $currentTenantId): int
    {
        return $this->tenant_one === $currentTenantId ? $this->tenant_two : $this->tenant_one;
    }
}