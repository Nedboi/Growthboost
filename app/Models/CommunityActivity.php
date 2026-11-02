<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

class CommunityActivity extends Model
{
    protected $fillable = [
        'community_id',
        'user_id',
        'type',
        'data',
        'ip_address',
        'user_agent',
    ];

    protected $casts = [
        'data' => 'array',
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

    const TYPE_JOINED = 'joined';

    const TYPE_LEFT = 'left';

    const TYPE_POST_SHARED = 'post_shared';

    const TYPE_COMMENT_ADDED = 'comment_added';

    const TYPE_MEMBER_APPROVED = 'member_approved';

    const TYPE_MEMBER_REJECTED = 'member_rejected';

    public function scopeForCommunity($query, int $communityId)
    {
        return $query->where('community_id', $communityId);
    }

    public function scopeRecent($query, int $limit = 50)
    {
        return $query->latest()->limit($limit);
    }
}
