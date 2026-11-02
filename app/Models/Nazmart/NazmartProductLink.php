<?php

namespace App\Models\Nazmart;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

/**
 * Identity mapping between a GrowthBoost post/product and the canonical
 * Nazmart product. Nazmart stays authoritative for transactional fields.
 */
class NazmartProductLink extends Model
{
    public const SYNC_PENDING = 'pending';
    public const SYNC_SYNCED = 'synced';
    public const SYNC_FAILED = 'failed';

    protected $fillable = [
        'uid',
        'tenant_id',
        'nazmart_store_link_id',
        'product_id',
        'social_post_id',
        'social_content_id',
        'nazmart_product_id',
        'nazmart_product_slug',
        'product_url',
        'payload',
        'channel_statuses',
        'sync_status',
        'last_synced_at',
        'last_error',
    ];

    protected $casts = [
        'payload' => 'array',
        'channel_statuses' => 'array',
        'last_synced_at' => 'datetime',
    ];

    protected static function booted(): void
    {
        static::creating(function (self $model): void {
            $model->uid = $model->uid ?? (string) Str::uuid();
        });
    }

    public function storeLink(): BelongsTo
    {
        return $this->belongsTo(NazmartStoreLink::class, 'nazmart_store_link_id');
    }

    /**
     * Record the outcome of one social channel for a product post.
     *
     * Best-effort and idempotent: merges a single channel entry into the
     * `channel_statuses` JSON map without touching product sync fields.
     * Never throws — social publishing must never break because of this.
     */
    public function recordChannelStatus(string $channel, string $status, ?string $externalId = null, ?string $url = null): void
    {
        try {
            $statuses = $this->channel_statuses ?? [];
            if (! is_array($statuses)) {
                $statuses = [];
            }

            $statuses[$channel] = array_filter([
                'status' => $status,
                'external_id' => $externalId,
                'url' => $url,
                'recorded_at' => now()->toIso8601String(),
            ], fn ($v) => $v !== null);

            $this->update(['channel_statuses' => $statuses]);
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::warning('[nazmart] channel status recording skipped', [
                'product_link_id' => $this->id ?? null,
                'channel' => $channel,
                'error' => $e->getMessage(),
            ]);
        }
    }

    /**
     * All GrowthBoost social post ids associated with this product link.
     * Multi-channel posts create one SocialPost row per channel; the first
     * id is kept in `social_post_id` (indexed) and the full set lives in
     * `payload.social_post_ids` (no extra migration needed).
     *
     * @return int[]
     */
    public function associatedPostIds(): array
    {
        $ids = [];
        if ($this->social_post_id) {
            $ids[] = (int) $this->social_post_id;
        }

        $payload = $this->payload ?? [];
        foreach ((array) ($payload['social_post_ids'] ?? []) as $id) {
            $ids[] = (int) $id;
        }

        return array_values(array_unique(array_filter($ids)));
    }
}
