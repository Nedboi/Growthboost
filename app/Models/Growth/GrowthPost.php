<?php

namespace App\Models\Growth;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Str;

class GrowthPost extends Model
{
    use SoftDeletes;

    protected $fillable = [
        'tenant_id',
        'pod_id',
        'product_id',
        'title',
        'caption',
        'media',
        'hashtags',
        'visibility',
        'likes',
        'comments',
        'shares',
        'type',
        'status',
    ];

    protected $casts = [
        'media' => 'array',
        'hashtags' => 'array',
        'likes' => 'integer',
        'comments' => 'integer',
        'shares' => 'integer',
    ];

    const TYPE_POST = 'post';

    const TYPE_VIDEO = 'video';

    const TYPE_REVIEW = 'review';

    const TYPE_UPDATE = 'update';

    const TYPE_CAMPAIGN = 'campaign';

    const TYPE_AI_GENERATED = 'ai_generated';

    const VISIBILITY_PUBLIC = 'public';

    const VISIBILITY_MEMBERS_ONLY = 'members_only';

    const VISIBILITY_PRIVATE = 'private';

    const STATUS_DRAFT = 'draft';

    const STATUS_PUBLISHED = 'published';

    const STATUS_ARCHIVED = 'archived';

    protected static function booted(): void
    {
        static::creating(function (Model $model) {
            $model->uid = Str::uuid();
        });
    }

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(\App\Models\Tenant::class, 'tenant_id');
    }

    public function pod(): BelongsTo
    {
        return $this->belongsTo(GrowthPod::class, 'pod_id');
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(\App\Models\Product::class, 'product_id');
    }

    public function scopeByStatus($query, string $status)
    {
        return $query->where('status', $status);
    }

    public function scopeByVisibility($query, string $visibility)
    {
        return $query->where('visibility', $visibility);
    }

    public function scopeForPod($query, int $podId)
    {
        return $query->where('pod_id', $podId);
    }

    public function scopePublished($query)
    {
        return $query->where('status', self::STATUS_PUBLISHED);
    }

    public function isPublic(): bool
    {
        return $this->visibility === self::VISIBILITY_PUBLIC;
    }

    public function isMembersOnly(): bool
    {
        return $this->visibility === self::VISIBILITY_MEMBERS_ONLY;
    }

    public function hasMedia(): bool
    {
        return ! empty($this->media);
    }

    public function hasUserLiked(int $userId): bool
    {
        return GrowthPostLike::where('post_id', $this->id)
            ->where('user_id', $userId)
            ->exists();
    }

    public function incrementLike(): void
    {
        $this->increment('likes');
    }

    public function decrementLike(): void
    {
        if ($this->likes > 0) {
            $this->decrement('likes');
        }
    }

    public function toggleLike(int $userId): bool
    {
        $existing = GrowthPostLike::where('post_id', $this->id)
            ->where('user_id', $userId)
            ->first();

        if ($existing) {
            $existing->delete();
            $this->decrement('likes');

            return false;
        }

        GrowthPostLike::create([
            'post_id' => $this->id,
            'tenant_id' => $this->tenant_id,
            'user_id' => $userId,
        ]);
        $this->increment('likes');

        return true;
    }
}
