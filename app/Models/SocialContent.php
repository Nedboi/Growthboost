<?php

namespace App\Models;

use App\Enums\StatusEnum;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

class SocialContent extends Model
{
    use HasFactory;

    protected $fillable = [
        'uid',
        'tenant_id',
        'social_account_id',
        'platform',
        'platform_post_id',
        'post_type',
        'caption',
        'description',
        'media_url',
        'thumbnail_url',
        'permalink',
        'published_at',
        'metadata',
        'platform_response',
        'sync_status',
        'conversion_status',
        'duplicate_checked_at',
        'duplicate_matches',
        'media_storage',
        'local_media_path',
        'extracted_frames',
        'product_id',
    ];

    protected $casts = [
        'published_at' => 'datetime',
        'metadata' => 'array',
        'platform_response' => 'array',
        'duplicate_checked_at' => 'datetime',
        'duplicate_matches' => 'array',
        'sync_status' => 'string',
        'conversion_status' => 'string',
        'media_storage' => 'string',
        'extracted_frames' => 'array',
    ];

    const STATUS_PENDING = 'pending';
    const STATUS_SYNCED = 'synced';
    const STATUS_FAILED = 'failed';
    const STATUS_CONVERTED = 'converted';

    // AI import queue lifecycle (mirrors SocialProductImport statuses)
    public const CONVERSION_NONE = 'none';
    public const CONVERSION_QUEUED = 'queued';
    public const CONVERSION_PROCESSING = 'processing';
    public const CONVERSION_READY_FOR_REVIEW = 'ready_for_review';
    public const CONVERSION_PUBLISHED = 'published';
    public const CONVERSION_FAILED = 'failed';
    public const CONVERSION_DUPLICATE = 'duplicate';
    public const CONVERSION_REJECTED = 'rejected';

    // Media storage modes (platform compliance)
    public const MEDIA_REFERENCE = 'reference';
    public const MEDIA_IMPORTED = 'imported';
    public const MEDIA_NEEDS_UPLOAD = 'needs_upload';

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

    /**
     * Products created from this post (via product_social_sources).
     */
    public function socialSources(): \Illuminate\Database\Eloquent\Relations\HasMany
    {
        return $this->hasMany(ProductSocialSource::class, 'social_media_item_id');
    }

    public function socialAccount(): BelongsTo
    {
        return $this->belongsTo(SocialAccount::class);
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    public function imports(): HasMany
    {
        return $this->hasMany(SocialProductImport::class);
    }

    public function latestImport()
    {
        return $this->hasOne(SocialProductImport::class)->latestOfMany();
    }

    public function scopeForTenant($query, int $tenantId)
    {
        return $query->where('tenant_id', $tenantId);
    }

    public function scopeByPlatform($query, string $platform)
    {
        return $query->where('platform', $platform);
    }

    public function scopeSynced($query)
    {
        return $query->where('sync_status', self::STATUS_SYNCED);
    }

    public function scopePendingConversion($query)
    {
        return $query->where('sync_status', self::STATUS_SYNCED)
            ->whereDoesntHave('product');
    }

    public function isConverted(): bool
    {
        return $this->sync_status === self::STATUS_CONVERTED || $this->product_id !== null;
    }

    public function isAwaitingConversion(): bool
    {
        // Freshly created rows may not have the DB default ('none') hydrated
        // yet, so treat null as CONVERSION_NONE.
        $status = $this->conversion_status ?? self::CONVERSION_NONE;

        return !$this->isConverted()
            && in_array($status, [
                self::CONVERSION_NONE,
                self::CONVERSION_FAILED,
                self::CONVERSION_REJECTED,
            ], true);
    }

    public function platformLabel(): string
    {
        return ucfirst($this->platform);
    }
}
