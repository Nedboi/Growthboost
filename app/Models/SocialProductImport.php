<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

/**
 * SocialProductImport
 *
 * Canonical mapping: social_content_id -> product_id, plus the commerce
 * platform details and the canonical product URL returned after publishing.
 */
class SocialProductImport extends Model
{
    protected $fillable = [
        'uid',
        'tenant_id',
        'social_content_id',
        'product_draft_id',
        'product_id',
        'commerce_platform',
        'commerce_product_id',
        'product_url',
        'status',
        'metadata',
        'failure_reason',
        'published_at',
    ];

    protected $casts = [
        'metadata' => 'array',
        'published_at' => 'datetime',
    ];

    // Queue / lifecycle statuses
    public const STATUS_QUEUED = 'queued';
    public const STATUS_PROCESSING = 'processing';
    public const STATUS_READY_FOR_REVIEW = 'ready_for_review';
    public const STATUS_PUBLISHED = 'published';
    public const STATUS_FAILED = 'failed';
    public const STATUS_DUPLICATE = 'duplicate';
    public const STATUS_REJECTED = 'rejected';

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

    public function socialContent(): BelongsTo
    {
        return $this->belongsTo(SocialContent::class);
    }

    public function productDraft(): BelongsTo
    {
        return $this->belongsTo(ProductDraft::class);
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    public function scopeForTenant($query, int $tenantId)
    {
        return $query->where('tenant_id', $tenantId);
    }

    public function scopeByStatus($query, string $status)
    {
        return $query->where('status', $status);
    }

    public function isPublished(): bool
    {
        return $this->status === self::STATUS_PUBLISHED;
    }
}