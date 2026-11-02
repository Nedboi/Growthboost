<?php

namespace App\Models\AI;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

class WorkerSetting extends Model
{
    protected $table = 'ai_worker_settings';

    protected $fillable = [
        'uid',
        'tenant_id',
        'worker_type',
        'mode',
        'limits',
        'message_style',
        'paused_until',
    ];

    protected $casts = [
        'limits' => 'array',
        'message_style' => 'array',
        'paused_until' => 'datetime',
    ];

    public const MODE_AUTO = 'auto';
    public const MODE_APPROVAL_REQUIRED = 'approval_required';
    public const MODE_HUMAN_ONLY = 'human_only';
    public const MODE_DISABLED = 'disabled';

    protected static function booted(): void
    {
        static::creating(function (Model $model) {
            $model->uid = (string) Str::uuid();
        });
    }

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(\App\Models\Tenant::class);
    }

    public function scopeForTenant($query, int $tenantId)
    {
        return $query->where('tenant_id', $tenantId);
    }
}