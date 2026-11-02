<?php

namespace App\Models\Analytics;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

class SeoAudit extends Model
{
    protected $fillable = [
        'tenant_id',
        'overall_score',
        'issues',
        'recommendations',
        'strengths',
        'metrics',
        'audited_at',
    ];

    protected $casts = [
        'issues' => 'array',
        'recommendations' => 'array',
        'strengths' => 'array',
        'metrics' => 'array',
        'audited_at' => 'datetime',
    ];

    protected static function boot()
    {
        parent::boot();

        static::creating(function (Model $model) {
            $model->uid = Str::uuid();
            $model->audited_at = now();
        });
    }

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(\App\Models\Tenant::class);
    }

    public function scopeForTenant($query, $tenantId)
    {
        return $query->where('tenant_id', $tenantId);
    }

    public function scopeRecent($query)
    {
        return $query->orderBy('audited_at', 'desc');
    }
}