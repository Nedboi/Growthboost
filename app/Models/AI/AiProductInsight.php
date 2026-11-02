<?php

namespace App\Models\AI;

use App\Models\Product;
use App\Models\Tenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Support\Str;

class AiProductInsight extends Model
{
    use HasFactory;

    protected $table = 'ai_product_insights';

    protected $fillable = [
        'tenant_id',
        'product_id',
        'views',
        'clicks',
        'cart_additions',
        'purchases',
        'conversion_rate',
        'trending_score',
        'recommendations',
        'cross_sell_opportunities',
        'upsell_opportunities',
        'last_analyzed_at',
    ];

    protected $casts = [
        'views' => 'integer',
        'clicks' => 'integer',
        'cart_additions' => 'integer',
        'purchases' => 'integer',
        'conversion_rate' => 'decimal:8:4',
        'trending_score' => 'integer',
        'recommendations' => 'array',
        'cross_sell_opportunities' => 'array',
        'upsell_opportunities' => 'array',
        'last_analyzed_at' => 'datetime',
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

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    public function scopeForTenant($query, int $tenantId)
    {
        return $query->where('tenant_id', $tenantId);
    }

    public function scopeByProduct($query, int $productId)
    {
        return $query->where('product_id', $productId);
    }

    public function scopeTrending($query, int $minScore = 70)
    {
        return $query->where('trending_score', '>=', $minScore);
    }

    public function updateFromProduct(Product $product): void
    {
        $this->update([
            'views' => $product->views,
            'total_sold' => $product->total_sold,
            'last_analyzed_at' => now(),
        ]);
    }
}