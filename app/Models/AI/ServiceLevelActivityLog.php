<?php

namespace App\Models\AI;

use App\Models\Tenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

class ServiceLevelActivityLog extends Model
{
    protected $fillable = [
        'tenant_id',
        'activity_type',
        'worker_type',
        'activity_id',
        'scheduled_at',
        'executed_at',
        'status',
        'retry_count',
        'approval_required',
        'approval_status',
        'error_message',
        'business_impact',
        'revenue_influenced',
    ];

    protected $casts = [
        'scheduled_at' => 'datetime',
        'executed_at' => 'datetime',
        'retry_count' => 'integer',
        'approval_required' => 'boolean',
        'approval_status' => 'array',
        'business_impact' => 'decimal:2',
        'revenue_influenced' => 'decimal:2',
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

    public function scopeByType($query, string $activityType)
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

    public function scopeCompleted($query)
    {
        return $query->where('status', 'completed');
    }

    public function markCompleted(?float $businessImpact = 0, ?float $revenueInfluenced = 0): void
    {
        $this->status = 'completed';
        $this->executed_at = now();
        $this->business_impact = $businessImpact;
        $this->revenue_influenced = $revenueInfluenced;
        $this->save();
    }

    public function markFailed(string $errorMessage, int $retryCount = 0): void
    {
        $this->status = 'failed';
        $this->error_message = $errorMessage;
        $this->retry_count = $retryCount;
        $this->save();
    }
}