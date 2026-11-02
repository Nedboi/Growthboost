<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CommunityBookmark extends Model
{
    /**
     * The engagement migration creates community_post_bookmarks; keep the
     * model bound to it explicitly (Laravel's pluralisation would guess
     * "community_bookmarks", which does not exist).
     */
    protected $table = 'community_post_bookmarks';

    protected $fillable = ['community_post_id', 'user_id'];

    public function post(): BelongsTo
    {
        return $this->belongsTo(CommunityPost::class, 'community_post_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
