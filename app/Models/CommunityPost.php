<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class CommunityPost extends Model
{
    protected $fillable = [
        'community_id',
        'user_id',
        'social_post_id',
        'product_id',
        'social_account_id',
        'platform',
        'external_post_id',
        'permalink',
        'title',
        'content',
        'preview_text',
        'preview_media',
        'media',
        'category',
        'type',
        'status',
        'feed_status',
        'likes_count',
        'comments_count',
        'saves_count',
        'edited_at',
        'shared_at',
        'published_at',
    ];

    protected $casts = [
        'shared_at' => 'datetime',
        'published_at' => 'datetime',
        'edited_at' => 'datetime',
        'preview_media' => 'array',
        'media' => 'array',
        'likes_count' => 'integer',
        'comments_count' => 'integer',
        'saves_count' => 'integer',
    ];

    const TYPE_SOCIAL_POST = 'social_post';

    const TYPE_EXTERNAL_LINK = 'external_link';

    const TYPE_DISCUSSION = 'discussion';

    const STATUS_PENDING = 'pending';

    const STATUS_APPROVED = 'approved';

    const STATUS_REJECTED = 'rejected';

    const FEED_VISIBLE = 'visible';

    const FEED_HIDDEN = 'hidden';

    /** Native composer categories used by the POD Community feed filters. */
    public const CATEGORIES = ['general', 'question', 'tip', 'showcase', 'success_story', 'challenge'];


    public function community(): BelongsTo
    {
        return $this->belongsTo(Community::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function socialPost(): BelongsTo
    {
        return $this->belongsTo(SocialPost::class);
    }

    public function socialAccount(): BelongsTo
    {
        return $this->belongsTo(SocialAccount::class);
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    public function likes(): HasMany
    {
        return $this->hasMany(CommunityPostLike::class, 'community_post_id');
    }

    public function comments(): HasMany
    {
        return $this->hasMany(CommunityComment::class, 'community_post_id');
    }

    public function bookmarks(): HasMany
    {
        return $this->hasMany(CommunityBookmark::class, 'community_post_id');
    }

    public function scopeVisible($query)
    {
        return $query->where(function ($q) {
            $q->whereNull('feed_status')->orWhere('feed_status', self::FEED_VISIBLE);
        });
    }

    public function isAvailable(): bool
    {
        return !$this->feed_status || $this->feed_status === self::FEED_VISIBLE;
    }
}
