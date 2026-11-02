<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AiOptimizationHistory extends Model
{
    use SoftDeletes;

    protected $fillable = [
        'tenant_id',
        'entity_type',
        'entity_id',
        'optimization_type',
        'changes_made',
        'before_score',
        'after_score',
        'approved_by',
        'approved_at',
    ];

    protected $casts = [
        'changes_made' => 'array',
        'before_score' => 'decimal:2',
        'after_score' => 'decimal:2',
        'approved_at' => 'datetime',
    ];

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }

    protected static function booted(): void
    {
        static::creating(function (self $model) {
            $model->uid = \Str::uuid();
        });
    }
}