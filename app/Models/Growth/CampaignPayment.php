<?php

namespace App\Models\Growth;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

class CampaignPayment extends Model
{
    use SoftDeletes;

    protected $fillable = [
        'campaign_id',
        'tenant_id',
        'amount',
        'payment_method',
        'payment_reference',
        'status',
        'payment_details',
        'failure_reason',
        'processed_at',
    ];

    protected $casts = [
        'amount' => 'decimal:2',
        'payment_details' => 'array',
        'processed_at' => 'datetime',
    ];

    const STATUS_PENDING = 'pending';
    const STATUS_PROCESSING = 'processing';
    const STATUS_COMPLETED = 'completed';
    const STATUS_FAILED = 'failed';
    const STATUS_REFUNDED = 'refunded';

    protected static function booted(): void
    {
        static::creating(function (Model $model) {
            $model->uid = Str::uuid();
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

    public function scopeByStatus($query, string $status)
    {
        return $query->where('status', $status);
    }

    public function isPending(): bool
    {
        return in_array($this->status, [self::STATUS_PENDING, self::STATUS_PROCESSING]);
    }

    public function isCompleted(): bool
    {
        return $this->status === self::STATUS_COMPLETED;
    }

    public function markAsCompleted(string $reference): void
    {
        $this->update([
            'status' => self::STATUS_COMPLETED,
            'payment_reference' => $reference,
            'processed_at' => now(),
        ]);
    }

    public function markAsFailed(string $reason): void
    {
        $this->update([
            'status' => self::STATUS_FAILED,
            'failure_reason' => $reason,
            'processed_at' => now(),
        ]);
    }

    public function refund(): void
    {
        $this->update([
            'status' => self::STATUS_REFUNDED,
        ]);
    }
}