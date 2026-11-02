<?php

namespace App\Models\AI;

use App\Models\Tenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

class AiExecutionLog extends Model
{
    protected $fillable = [
        'tenant_id',
        'worker_type',
        'task_type',
        'input',
        'output',
        'status',
        'tokens_used',
        'tokens_cost',
        'duration_ms',
        'provider',
        'model',
        'error_message',
        'started_at',
        'completed_at',
    ];

    protected $casts = [
        'input' => 'array',
        'output' => 'array',
        'tokens_used' => 'integer',
        'tokens_cost' => 'decimal:6',
        'duration_ms' => 'integer',
        'started_at' => 'datetime',
        'completed_at' => 'datetime',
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

    public function scopeByWorker($query, string $workerType)
    {
        return $query->where('worker_type', $workerType);
    }

    public function scopeCompleted($query)
    {
        return $query->where('status', 'completed');
    }

    public function scopeFailed($query)
    {
        return $query->where('status', 'failed');
    }

    public function complete(array $output, int $tokensUsed = 0, int $durationMs = 0): void
    {
        $this->status = 'completed';
        $this->output = $output;
        $this->tokens_used = $tokensUsed;
        $this->duration_ms = $durationMs;
        $this->completed_at = now();
        $this->save();
    }

    public function fail(string $errorMessage): void
    {
        $this->status = 'failed';
        $this->error_message = $errorMessage;
        $this->completed_at = now();
        $this->save();
    }
}