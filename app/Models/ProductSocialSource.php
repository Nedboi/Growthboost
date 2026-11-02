<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

/**
 * ProductSocialSource
 *
 * Source provenance: which social media item created a product.
 * Columns per spec: product_id, social_media_item_id, tenant_id, platform,
 * external_media_id. Written once by SocialProductPublishWorker on publish
 * success (primary destination).
 */
class ProductSocialSource extends Model
{
    protected $fillable = [
        'uid',
        'tenant_id',
        'product_id',
        'social_media_item_id',
        'platform',
        'external_media_id',
    ];

    protected static function booted()
    {
        static::creating(function (Model $model) {
            $model->uid = $model->uid ?? Str::uuid();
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

    /**
     * The source social media item (social_contents row).
     */
    public function socialContent(): BelongsTo
    {
        return $this->belongsTo(SocialContent::class, 'social_media_item_id');
    }

    public function scopeForTenant($query, int $tenantId)
    {
        return $query->where('tenant_id', $tenantId);
    }

    public function scopeForProduct($query, int $productId)
    {
        return $query->where('product_id', $productId);
    }

    public function scopeForSocialContent($query, int $socialContentId)
    {
        return $query->where('social_media_item_id', $socialContentId);
    }

    /**
     * Answer "which social post created this product?" — tenant-scoped.
     *
     * @return \Illuminate\Database\Eloquent\Collection<int, self>
     */
    public static function sourcesForProduct(int $tenantId, int $productId)
    {
        return static::forTenant($tenantId)
            ->forProduct($productId)
            ->with('socialContent:id,tenant_id,platform,platform_post_id,caption,permalink,thumbnail_url,media_url,published_at')
            ->get();
    }
}
