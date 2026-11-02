<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

class CommunityNotification extends Model
{
    protected $fillable = [
        'community_id',
        'feed_item_id',
        'user_id',
        'actor_id',
        'type',
        'title',
        'message',
        'data',
        'is_read',
        'read_at',
        'delivery',
    ];

    protected $casts = [
        'data' => 'array',
        'is_read' => 'boolean',
        'read_at' => 'datetime',
    ];

    protected static function boot()
    {
        parent::boot();

        static::creating(function (Model $model) {
            $model->uid = Str::uuid();
        });
    }

    public function community(): BelongsTo
    {
        return $this->belongsTo(Community::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    const TYPE_POST_SHARED = 'post_shared';

    const TYPE_NEW_MEMBER = 'new_member';

    const TYPE_MEMBER_APPROVED = 'member_approved';

    const TYPE_RULE_VIOLATION = 'rule_violation';

    const TYPE_COMMUNITY_ANNOUNCEMENT = 'community_announcement';

    const TYPE_MENTION = 'mention';

    const TYPE_COMMENT = 'comment';

    public function markAsRead(): void
    {
        $this->update([
            'is_read' => true,
            'read_at' => now(),
        ]);
    }

    public function scopeUnread($query)
    {
        return $query->where('is_read', false);
    }

    public function scopeForUser($query, int $userId)
    {
        return $query->where('user_id', $userId);
    }
}
