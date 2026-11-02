<?php

namespace App\Models\AI;

use App\Models\Tenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Support\Str;

class AiWorkerRun extends Model
{
    use HasFactory;

    protected $table = 'ai_worker_runs';

    protected $fillable = [
        'tenant_id',
        'worker',
        'task',
        'input_reference',
        'execution_time_ms',
        'model',
        'tokens_used',
        'cost',
        'result_status',
        'error',
        'output_reference',
    ];

    protected $casts = [
        'execution_time_ms' => 'integer',
        'tokens_used' => 'integer',
        'cost' => 'decimal:10:6',
        'result_status' => 'string',
    ];

    protected static function booted()
    {
        static::creating(function (Model $model) {
            $model->uid = Str::uuid();
        });
    }

    const STATUS_PENDING = 'pending';
    const STATUS_STARTED = 'started';
    const STATUS_SUCCESS = 'success';
    const STATUS_FAILED = 'failed';

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }

    public function scopeForTenant($query, int $tenantId)
    {
        return $query->where('tenant_id', $tenantId);
    }

    public function scopeByWorker($query, string $worker)
    {
        return $query->where('worker', $worker);
    }

    public function scopeSuccess($query)
    {
        return $query->where('result_status', self::STATUS_SUCCESS);
    }

    public function scopeFailed($query)
    {
        return $query->where('result_status', self::STATUS_FAILED);
    }
}