<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AiLearningLog extends Model
{
    use SoftDeletes;

    protected $fillable = [
        'tenant_id',
        'event_type',
        'event_data',
        'action_taken',
        'outcome_score_before',
        'outcome_score_after',
        'result_description',
    ];

    protected $casts = [
        'event_data' => 'array',
        'outcome_score_before' => 'decimal:2',
        'outcome_score_after' => 'decimal:2',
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