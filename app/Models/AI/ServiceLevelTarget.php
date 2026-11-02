<?php

namespace App\Models\AI;

use App\Models\Tenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

class ServiceLevelTarget extends Model
{
    protected $fillable = [
        'tenant_id',
        'activity_type',
        'frequency',
        'target_count',
        'completed_count',
        'missed_count',
        'period_start',
        'period_end',
        'status',
    ];

    protected $casts = [
        'target_count' => 'integer',
        'completed_count' => 'integer',
        'missed_count' => 'integer',
        'period_start' => 'datetime',
        'period_end' => 'datetime',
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

    public function scopeByActivity($query, string $activityType)
    {
        return $query->where('activity_type', $activityType);
    }

    public function scopeByStatus($query, string $status)
    {
        return $query->where('status', $status);
    }

    public function scopePending($query)
    {
        return $query->where('status', 'pending');
    }

    public function getRemainingCount(): int
    {
        return max(0, $this->target_count - $this->completed_count);
    }

    public function getCompletionRate(): float
    {
        if ($this->target_count === 0) {
            return 0;
        }

        return ($this->completed_count / $this->target_count) * 100;
    }

    public function markCompleted(int $count = 1): void
    {
        $this->completed_count += $count;
        $this->status = $this->completed_count >= $this->target_count ? 'completed' : 'in_progress';
        $this->save();
    }

    public function markMissed(int $count = 1): void
    {
        $this->missed_count += $count;
        $this->status = 'missed';
        $this->save();
    }

    public function isOverdue(): bool
    {
        return $this->period_end->isPast() && $this->status !== 'completed';
    }
}