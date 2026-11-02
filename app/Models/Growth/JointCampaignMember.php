<?php

namespace App\Models\Growth;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

class JointCampaignMember extends Model
{
    use SoftDeletes;

    protected $fillable = [
        'campaign_id',
        'tenant_id',
        'payment_status',
        'contribution_amount',
        'payment_reference',
        'paid_at',
        'joined_at',
    ];

    protected $casts = [
        'contribution_amount' => 'decimal:2',
        'paid_at' => 'datetime',
        'joined_at' => 'datetime',
    ];

    const PAYMENT_PENDING = 'pending';
    const PAYMENT_PAID = 'paid';
    const PAYMENT_REFUNDED = 'refunded';
    const PAYMENT_FAILED = 'failed';

    protected static function booted(): void
    {
        static::creating(function (Model $model) {
            $model->uid = Str::uuid();
            $model->joined_at = now();
        });
    }

    public function campaign(): BelongsTo
    {
        return $this->belongsTo(JointCampaign::class, 'campaign_id');
    }

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(\App\Models\Tenant::class, 'tenant_id');
    }

    public function scopeByPaymentStatus($query, string $status)
    {
        return $query->where('payment_status', $status);
    }

    public function isPaid(): bool
    {
        return $this->payment_status === self::PAYMENT_PAID;
    }

    public function markAsPaid(string $reference = null, float $amount = null): void
    {
        $this->update([
            'payment_status' => self::PAYMENT_PAID,
            'payment_reference' => $reference,
            'contribution_amount' => $amount ?? $this->contribution_amount,
            'paid_at' => now(),
        ]);
    }

    public function markAsFailed(string $reason = null): void
    {
        $this->update([
            'payment_status' => self::PAYMENT_FAILED,
            'payment_reference' => $reason,
        ]);
    }

    public function refund(): void
    {
        $this->update([
            'payment_status' => self::PAYMENT_REFUNDED,
        ]);
    }
}