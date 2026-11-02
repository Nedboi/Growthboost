<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Factories\HasFactory;

class BusinessPrediction extends Model
{
    use HasFactory;

    protected $fillable = [
        'tenant_id',
        'prediction_type',
        'data',
        'confidence',
        'valid_from',
        'valid_until',
    ];

    protected $casts = [
        'data' => 'array',
        'confidence' => 'decimal:2',
        'valid_from' => 'datetime',
        'valid_until' => 'datetime',
    ];

    public const TYPE_SALES_FORECAST = 'sales_forecast';
    public const TYPE_DEMAND_FORECAST = 'demand_forecast';
    public const TYPE_CHURN_PREDICTION = 'churn_prediction';
    public const TYPE_CROSS_SELL = 'cross_sell';
    public const TYPE_UPSELL = 'upsell';
    public const TYPE_TRENDING = 'trending_products';
    public const TYPE_TURNOVER = 'inventory_turnover';

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }

    public function scopeActive($query)
    {
        return $query->where('valid_from', '<=', now())
            ->where('valid_until', '>=', now());
    }

    public function scopeByType($query, string $type)
    {
        return $query->where('prediction_type', $type);
    }
}