<?php

namespace App\Models;

use App\Traits\Filterable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Builder;

class Content extends Model
{
    use Filterable;

    protected $fillable = [
        'uid',
        'user_id',
        'admin_id',
        'name',
        'slug',
        'content',
        'notes',
        'status',
        'type',
    ];

    const TYPE_TEXT = 'text';

    const TYPE_IMAGE = 'image';

    const TYPE_VIDEO = 'video';

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function socialPosts(): HasMany
    {
        return $this->hasMany(SocialPost::class);
    }

    public function platformVersions(): HasMany
    {
        return $this->hasMany(ContentPlatformVersion::class);
    }

    /**
     * Scope: text-type contents
     */
    public function scopeText(Builder $query): Builder
    {
        return $query->where('type', self::TYPE_TEXT)->orWhereNull('type');
    }

    /**
     * Scope: image-type contents
     */
    public function scopeImage(Builder $query): Builder
    {
        return $query->where('type', self::TYPE_IMAGE);
    }

    /**
     * Scope: video-type contents
     */
    public function scopeVideo(Builder $query): Builder
    {
        return $query->where('type', self::TYPE_VIDEO);
    }
}