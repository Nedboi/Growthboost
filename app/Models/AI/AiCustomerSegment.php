<?php

namespace App\Models\AI;

use App\Models\Tenant;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Support\Str;

class AiCustomerSegment extends Model
{
    use HasFactory;

    protected $fillable = [
        'tenant_id',
        'segment_name',
        'customer_ids',
        'criteria',
        'member_count',
        'created_by',
        'expires_at',
    ];

    protected $casts = [
        'customer_ids' => 'array',
        'criteria' => 'array',
        'member_count' => 'integer',
        'expires_at' => 'datetime',
    ];

    protected static function booted()
    {
        static::creating(function (Model $model) {
            $model->uid = Str::uuid();
        });
    }

    const SEGMENT_NEW_CUSTOMER = 'new_customer';
    const SEGMENT_REPEAT_CUSTOMER = 'repeat_customer';
    const SEGMENT_HIGH_VALUE_CUSTOMER = 'high_value_customer';
    const SEGMENT_AT_RISK_CUSTOMER = 'at_risk_customer';
    const SEGMENT_DORMANT_CUSTOMER = 'dormant_customer';
    const SEGMENT_PRICE_SENSITIVE = 'price_sensitive';
    const SEGMENT_CATEGORY_INTEREST = 'category_interest';
    const SEGMENT_HIGH_INTENT = 'high_intent';

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function scopeForTenant($query, int $tenantId)
    {
        return $query->where('tenant_id', $tenantId);
    }

    public function scopeByName($query, string $name)
    {
        return $query->where('segment_name', $name);
    }

    public function isExpired(): bool
    {
        return $this->expires_at && $this->expires_at->isPast();
    }
}