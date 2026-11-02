<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Factories\HasFactory;

class Product extends Model
{
    use HasFactory, SoftDeletes;

    protected $fillable = [
        'tenant_id',
        'sku',
        'name',
        'slug',
        'description',
        'short_description',
        'category',
        'subcategory',
        'brand',
        'price',
        'regular_price',
        'sale_price',
        'cost_price',
        'compare_price',
        'currency',
        'stock',
        'min_stock',
        'in_stock',
        'backorders_allowed',
        'status',
        'weight',
        'dimensions',
        'images',
        'variants',
        'tags',
        'seo_title',
        'seo_description',
        'views',
        'total_sold',
        'intelligence',
        'last_intelligence_update',
        'social_content',
        'last_content_update',
        'seo_content',
        'last_seo_update',
        'external_id',
        'external_source',
    ];

    protected $casts = [
        'price' => 'decimal:2',
        'regular_price' => 'decimal:2',
        'sale_price' => 'decimal:2',
        'cost_price' => 'decimal:2',
        'compare_price' => 'decimal:2',
        'stock' => 'integer',
        'min_stock' => 'integer',
        'in_stock' => 'boolean',
        'backorders_allowed' => 'boolean',
        'views' => 'integer',
        'total_sold' => 'integer',
        'images' => 'array',
        'variants' => 'array',
        'tags' => 'array',
        'intelligence' => 'array',
        'last_intelligence_update' => 'datetime',
        'social_content' => 'array',
        'last_content_update' => 'datetime',
        'seo_content' => 'array',
        'last_seo_update' => 'datetime',
        'status' => 'string',
    ];

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }

    /**
     * Provenance: the social post(s) this product was created from.
     */
    public function socialSources(): \Illuminate\Database\Eloquent\Relations\HasMany
    {
        return $this->hasMany(ProductSocialSource::class, 'product_id');
    }

    public function scopeActive($query)
    {
        return $query->where('status', 'active');
    }

    public function scopeByCategory($query, string $category)
    {
        return $query->where('category', $category);
    }

    public function scopeInStock($query)
    {
        return $query->where('in_stock', true)
            ->where('stock', '>', 0);
    }

    public function scopeLowStock($query, int $threshold = 10)
    {
        return $query->where('stock', '<=', $threshold)
            ->where('stock', '>', 0);
    }

    public function scopeForTenant($query, int $tenantId)
    {
        return $query->where('tenant_id', $tenantId);
    }

    public function scopeSearch($query, string $term)
    {
        return $query->where(function ($q) use ($term) {
            $q->where('name', 'like', "%{$term}%")
              ->orWhere('sku', 'like', "%{$term}%")
              ->orWhere('description', 'like', "%{$term}%");
        });
    }

    public function getImageUrlAttribute(): ?string
    {
        return $this->images[0] ?? null;
    }

    public function getPriceAttribute($value)
    {
        return $value ?? 0;
    }

    public function getDiscountPercentageAttribute(): float
    {
        if (!$this->regular_price || $this->regular_price <= 0) {
            return 0;
        }

        return round((($this->regular_price - $this->sale_price ?? $this->price) / $this->regular_price) * 100, 2);
    }

    public function isOnSale(): bool
    {
        return $this->sale_price !== null && $this->sale_price < $this->regular_price;
    }

    public function getIntelligenceAttribute($value)
    {
        return $value ? json_decode($value, true) : null;
    }

    public function setIntelligenceAttribute($value): void
    {
        $this->attributes['intelligence'] = is_array($value) ? json_encode($value) : $value;
    }

    public function getRouteToSite(): string
    {
        $tenantUrl = config('app.url') . '/p/' . $this->slug;
        return $tenantUrl;
    }

    public function getFormattedPriceAttribute(): string
    {
        $currency = $this->currency ?? 'USD';
        $symbol = $this->getCurrencySymbol($currency);
        $price = number_format($this->price, 2);

        return $symbol . ' ' . $price;
    }

    public function getFormattedSalePriceAttribute(): ?string
    {
        if (!$this->isOnSale()) {
            return null;
        }

        $currency = $this->currency ?? 'USD';
        $symbol = $this->getCurrencySymbol($currency);
        $price = number_format($this->sale_price, 2);

        return $symbol . ' ' . $price;
    }

    protected function getCurrencySymbol(string $currency): string
    {
        $symbols = [
            'USD' => '$',
            'NGN' => '₦',
            'EUR' => '€',
            'GBP' => '£',
            'JPY' => '¥',
            'CAD' => 'CA$',
        ];

        return $symbols[$currency] ?? $currency;
    }
}