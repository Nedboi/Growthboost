<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SocialScore extends Model
{
    protected $fillable = [
        'tenant_id',
        'platform',
        'engagement_score',
        'reach_score',
        'visibility_score',
        'conversion_score',
        'metrics',
        'recommendations',
        'scored_at',
    ];

    protected $casts = [
        'engagement_score' => 'decimal:2',
        'reach_score' => 'decimal:2',
        'visibility_score' => 'decimal:2',
        'conversion_score' => 'decimal:2',
        'metrics' => 'array',
        'recommendations' => 'array',
        'scored_at' => 'datetime',
    ];

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }

    protected static function booted(): void
    {
        static::creating(function (self $model) {
            $model->uid = \Str::uuid();
            $model->scored_at = now();
        });
    }
}
