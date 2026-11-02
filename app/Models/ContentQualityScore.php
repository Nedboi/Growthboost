<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ContentQualityScore extends Model
{
    use SoftDeletes;

    protected $fillable = [
        'tenant_id',
        'post_id',
        'overall_score',
        'readability_score',
        'grammar_score',
        'cta_score',
        'hashtag_score',
        'emoji_score',
        'improvements_made',
        'recommendations',
        'scored_at',
    ];

    protected $casts = [
        'overall_score' => 'decimal:2',
        'readability_score' => 'decimal:2',
        'grammar_score' => 'decimal:2',
        'cta_score' => 'decimal:2',
        'hashtag_score' => 'decimal:2',
        'emoji_score' => 'decimal:2',
        'improvements_made' => 'array',
        'recommendations' => 'array',
        'scored_at' => 'datetime',
    ];

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }

    public function post(): BelongsTo
    {
        return $this->belongsTo(SocialPost::class);
    }

    protected static function booted(): void
    {
        static::creating(function (self $model) {
            $model->uid = \Str::uuid();
            $model->scored_at = now();
        });
    }
}