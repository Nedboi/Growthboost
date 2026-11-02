<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class OptimizationReport extends Model
{
    use SoftDeletes;

    protected $fillable = [
        'tenant_id',
        'entity_type',
        'entity_id',
        'seo_score_before',
        'seo_score_after',
        'smo_score_before',
        'smo_score_after',
        'visibility_improvement',
        'expected_engagement_lift',
        'recommendations',
        'generated_at',
    ];

    protected $casts = [
        'seo_score_before' => 'decimal:5:2',
        'seo_score_after' => 'decimal:5:2',
        'smo_score_before' => 'decimal:5:2',
        'smo_score_after' => 'decimal:5:2',
        'visibility_improvement' => 'decimal:5:2',
        'expected_engagement_lift' => 'decimal:5:2',
        'recommendations' => 'array',
        'generated_at' => 'datetime',
    ];

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }

    protected static function booted(): void
    {
        static::creating(function (self $model) {
            $model->uid = \Str::uuid();
            $model->generated_at = now();
        });
    }

    public function entity()
    {
        return $this->morphTo();
    }
}