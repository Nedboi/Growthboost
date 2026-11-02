<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

class Referral extends Model
{
    protected $fillable = [
        'uid',
        'tenant_id',
        'referrer_id',
        'referred_user_id',
        'referral_code',
        'referral_link',
        'clicks',
        'status',
        'revenue_attributed',
        'reward',
        'converted_at',
        'rewarded_at',
    ];

    protected $casts = [
        'reward' => 'array',
        'converted_at' => 'datetime',
        'rewarded_at' => 'datetime',
    ];

    public const STATUS_INVITED = 'invited';
    public const STATUS_CLICKED = 'clicked';
    public const STATUS_JOINED = 'joined';
    public const STATUS_CONVERTED = 'converted';
    public const STATUS_REWARDED = 'rewarded';

    protected static function booted(): void
    {
        static::creating(function (Model $model) {
            $model->uid = (string) Str::uuid();
            $model->referral_code ??= strtoupper(Str::random(8));
        });
    }

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }

    public function referrer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'referrer_id');
    }

    public function referredUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'referred_user_id');
    }

    public function scopeForTenant($query, int $tenantId)
    {
        return $query->where('tenant_id', $tenantId);
    }
}