<?php

namespace App\Models\AI;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

/**
 * Execution log row for one AI tool call (Phase 12).
 *
 * Table: ai_tool_executions
 *
 * NOTE: previously declared `App\Services\AI\Tools\AiToolExecution` from this
 * Models path, so `App\Models\AI\AiToolExecution` (the FQCN every consumer
 * imports) never resolved — autoload failed silently (swallowed by
 * ToolExecutionLogger's catch) and a second attempt re-included the file,
 * fataling with "Cannot redeclare class". Namespace now matches PSR-4 path.
 */
class AiToolExecution extends Model
{
    use \Illuminate\Database\Eloquent\Factories\HasFactory;

    protected $table = 'ai_tool_executions';

    protected $fillable = [
        'uid', 'tenant_id', 'user_id', 'worker', 'tool_name',
        'arguments_hash', 'arguments_reference', 'execution_status',
        'result_summary', 'error_code', 'error', 'duration_ms',
        'correlation_id', 'approval_id',
        'replayed_from_id', 'resolution', 'resolved_by', 'resolved_at',
    ];

    protected $casts = [
        'arguments_reference' => 'array',
        'duration_ms' => 'integer',
        'resolved_at' => 'datetime',
    ];

    const STATUS_SUCCESS = 'success';
    const STATUS_FAILED = 'failed';
    const STATUS_DENIED = 'denied';
    const STATUS_APPROVAL_PENDING = 'approval_pending';
    const STATUS_EXECUTED = 'executed';

    /** Approval lifecycle (Milestone 10) — resolution of an approval_pending row. */
    const RESOLUTION_APPROVED = 'approved';
    const RESOLUTION_DENIED = 'denied';

    protected static function booted(): void
    {
        static::creating(function (Model $model) {
            $model->uid = $model->uid ?? Str::uuid();
        });
    }

    public function tenant(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
        return $this->belongsTo(\App\Models\Tenant::class);
    }
}
