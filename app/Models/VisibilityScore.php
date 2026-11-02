<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class VisibilityScore extends Model
{
    use SoftDeletes;

    protected $fillable = [
        'tenant_id',
        'product_id',
        'overall_score',
        'impressions_score',
        'clicks_score',
        'ctr_score',
        'sales_score',
        'wishlist_score',
        'cart_score',
        'performance_data',
        'recommendations',
        'scored_at',
    ];

    protected $casts = [
        'overall_score' => 'decimal:2',
        'impressions_score' => 'decimal:2',
        'clicks_score' => 'decimal:2',
        'ctr_score' => 'decimal:2',
        'sales_score' => 'decimal:2',
        'wishlist_score' => 'decimal:2',
        'cart_score' => 'decimal:2',
        'performance_data' => 'array',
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