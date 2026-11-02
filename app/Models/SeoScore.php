<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SeoScore extends Model
{
    protected $fillable = [
        'tenant_id',
        'product_id',
        'overall_score',
        'title_score',
        'meta_description_score',
        'keyword_usage_score',
        'image_alt_score',
        'internal_linking_score',
        'structured_data_score',
        'keywords_found',
        'recommendations',
        'scored_at',
    ];

    protected $casts = [
        'overall_score' => 'decimal:2',
        'title_score' => 'decimal:2',
        'meta_description_score' => 'decimal:2',
        'keyword_usage_score' => 'decimal:2',
        'image_alt_score' => 'decimal:2',
        'internal_linking_score' => 'decimal:2',
        'structured_data_score' => 'decimal:2',
        'keywords_found' => 'array',
        'recommendations' => 'array',
        'scored_at' => 'datetime',
    ];

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    protected static function booted(): void
    {
        static::creating(function (self $model) {
            $model->uid = \Str::uuid();
            $model->scored_at = now();
        });
    }
}
