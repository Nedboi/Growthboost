<?php

namespace App\Models\Growth;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

class TrustScore extends Model
{
    use SoftDeletes;

    protected $fillable = [
        'tenant_id',
        'total_rank',
        'response_rate_score',
        'payment_history_score',
        'collaboration_score',
        'content_quality_score',
        'overall_score',
        'details',
        'calculated_at',
    ];

    protected $casts = [
        'total_rank' => 'integer',
        'response_rate_score' => 'integer',
        'payment_history_score' => 'integer',
        'collaboration_score' => 'integer',
        'content_quality_score' => 'integer',
        'overall_score' => 'decimal:2',
        'details' => 'array',
        'calculated_at' => 'datetime',
    ];

    protected static function booted(): void
    {
        static::creating(function (Model $model) {
            $model->uid = Str::uuid();
            $model->calculated_at = now();
        });
    }

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(\App\Models\Tenant::class, 'tenant_id');
    }

    public function scopeByRank($query, int $minRank)
    {
        return $query->where('total_rank', '<=', $minRank);
    }

    public function scopeByScore($query, float $minScore)
    {
        return $query->where('overall_score', '>=', $minScore);
    }

    public function isTopRank(): bool
    {
        return $this->total_rank <= 10;
    }

    public function isVerified(): bool
    {
        return $this->overall_score >= 70;
    }

    public function calculateScore(): void
    {
        $scores = [
            $this->response_rate_score,
            $this->payment_history_score,
            $this->collaboration_score,
            $this->content_quality_score,
        ];

        $this->overall_score = array_sum($scores) / count($scores);
        $this->calculated_at = now();
        $this->save();
    }

    public function updateScore(string $component, int $score): void
    {
        $this->{$component} = min(100, max(0, $score));
        $this->calculateScore();
    }
}