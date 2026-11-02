<?php

namespace App\Models\AI;

use App\Models\Tenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

class AiEvent extends Model
{
    protected $fillable = [
        'tenant_id',
        'type',
        'worker_type',
        'payload',
        'status',
        'priority',
        'attempt',
        'correlation_id',
        'processed_at',
        'error_message',
    ];

    protected $casts = [
        'payload' => 'array',
        'processed_at' => 'datetime',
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

    public function scopePending($query)
    {
        return $query->where('status', 'pending');
    }

    public function scopeByWorker($query, string $workerType)
    {
        return $query->where('worker_type', $workerType);
    }

    public function markAsProcessed(): void
    {
        $this->status = 'processed';
        $this->processed_at = now();
        $this->save();
    }

    public function markAsFailed(string $errorMessage): void
    {
        $this->status = 'failed';
        $this->error_message = $errorMessage;
        $this->save();
    }

    public function incrementAttempt(): void
    {
        $this->attempt += 1;
        $this->save();
    }
}