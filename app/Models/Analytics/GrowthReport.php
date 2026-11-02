<?php

namespace App\Models\Analytics;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

class GrowthReport extends Model
{
    protected $fillable = [
        'tenant_id',
        'period',
        'start_date',
        'end_date',
        'health_score',
        'metrics',
        'recommendations',
        'action_items',
        'generated_at',
    ];

    protected $casts = [
        'metrics' => 'array',
        'recommendations' => 'array',
        'action_items' => 'array',
        'start_date' => 'date',
        'end_date' => 'date',
        'generated_at' => 'datetime',
    ];

    protected static function boot()
    {
        parent::boot();

        static::creating(function (Model $model) {
            $model->uid = Str::uuid();
            $model->generated_at = now();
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

    public function scopeByPeriod($query, string $period)
    {
        return $query->where('period', $period);
    }

    public function scopeRecent($query)
    {
        return $query->orderBy('generated_at', 'desc');
    }
}