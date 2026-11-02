<?php

namespace App\Models\AI;

use App\Models\Tenant;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Support\Str;

class AiLearningRecord extends Model
{
    use HasFactory;

    protected $table = 'ai_learning_records';

    protected $fillable = [
        'tenant_id',
        'event_type',
        'event_data',
        'action_type',
        'outcome_score_before',
        'outcome_score_after',
        'result_description',
        'conversion_improvement',
    ];

    protected $casts = [
        'event_data' => 'array',
        'outcome_score_before' => 'decimal:8:2',
        'outcome_score_after' => 'decimal:8:2',
        'conversion_improvement' => 'decimal:8:4',
    ];

    protected static function booted()
    {
        static::creating(function (Model $model) {
            $model->uid = Str::uuid();
        });
    }

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }

    public function scopeForTenant($query, int $tenantId)
    {
        return $query->where('tenant_id', $tenantId);
    }

    public function scopeByEventType($query, string $eventType)
    {
        return $query->where('event_type', $eventType);
    }

    public function getWorseThanThreshold(int $threshold = 0): bool
    {
        return $this->conversion_improvement < $threshold;
    }

    public function getBetterThanThreshold(int $threshold = 0): bool
    {
        return $this->conversion_improvement > $threshold;
    }
}