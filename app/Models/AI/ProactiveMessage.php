<?php

namespace App\Models\AI;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

/**
 * Governance ledger for every AI-initiated customer contact attempt.
 * Records both SENT and SUPPRESSED (with reason) messages so the owner can
 * audit exactly what the AI workforce did and why.
 */
class ProactiveMessage extends Model
{
    protected $table = 'ai_proactive_messages';

    protected $fillable = [
        'uid',
        'tenant_id',
        'user_id',
        'worker_type',
        'trigger_event',
        'channel',
        'message',
        'state',
        'suppress_reason',
        'context',
        'idempotency_key',
        'sent_at',
    ];

    protected $casts = [
        'context' => 'array',
        'sent_at' => 'datetime',
    ];

    public const STATE_SENT = 'sent';
    public const STATE_SUPPRESSED = 'suppressed';
    public const STATE_FAILED = 'failed';
    public const STATE_APPROVAL_PENDING = 'approved_pending';

    protected static function booted(): void
    {
        static::creating(function (Model $model) {
            $model->uid = (string) Str::uuid();
            $model->idempotency_key ??= (string) Str::uuid();
        });
    }

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(\App\Models\Tenant::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(\App\Models\User::class);
    }

    public function scopeForTenant($query, int $tenantId)
    {
        return $query->where('tenant_id', $tenantId);
    }
}