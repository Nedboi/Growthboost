<?php

namespace App\Models\Growth;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

class GrowthExchangeRequest extends Model
{
    protected $fillable = [
        'tenant_one',
        'tenant_two',
        'status',
        'message',
        'accepted_at',
        'completed_at',
        'requested_by',
        'accepted_by',
    ];

    protected $casts = [
        'accepted_at' => 'datetime',
        'completed_at' => 'datetime',
    ];

    const STATUS_PENDING = 'pending';

    const STATUS_ACCEPTED = 'accepted';

    const STATUS_DECLINED = 'declined';

    const STATUS_COMPLETED = 'completed';

    const STATUS_CANCELLED = 'cancelled';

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

    public function requestedBy(): BelongsTo
    {
        return $this->belongsTo(\App\Models\User::class, 'requested_by');
    }

    public function acceptedBy(): BelongsTo
    {
        return $this->belongsTo(\App\Models\User::class, 'accepted_by');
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

    public function isPending(): bool
    {
        return $this->status === self::STATUS_PENDING;
    }

    public function isAccepted(): bool
    {
        return $this->status === self::STATUS_ACCEPTED;
    }

    public function isCompleted(): bool
    {
        return $this->status === self::STATUS_COMPLETED;
    }

    public function accept(int $userId): void
    {
        $this->update([
            'status' => self::STATUS_ACCEPTED,
            'accepted_at' => now(),
            'accepted_by' => $userId,
        ]);
    }

    public function complete(): void
    {
        $this->update([
            'status' => self::STATUS_COMPLETED,
            'completed_at' => now(),
        ]);
    }

    public function decline(): void
    {
        $this->update([
            'status' => self::STATUS_DECLINED,
        ]);
    }

    public function cancel(): void
    {
        $this->update([
            'status' => self::STATUS_CANCELLED,
        ]);
    }
}
