<?php

namespace App\Models\Growth;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

class GrowthPostShare extends Model
{
    protected $fillable = [
        'post_id',
        'tenant_id',
        'user_id',
        'platform',
        'platform_share_id',
        'shared_to',
        'share_message',
        'shared_at',
    ];

    protected $casts = [
        'shared_to' => 'array',
        'shared_at' => 'datetime',
    ];

    const PLATFORM_INSTAGRAM = 'instagram';
    const PLATFORM_FACEBOOK = 'facebook';
    const PLATFORM_TIKTOK = 'tiktok';
    const PLATFORM_LINKEDIN = 'linkedin';
    const PLATFORM_X = 'x';

    const SHARE_TO_STORY = 'story';
    const SHARE_TO_FEED = 'feed';

    protected static function booted(): void
    {
        static::creating(function (Model $model) {
            $model->uid = Str::uuid();
            $model->shared_at = now();
        });
    }

    public function post(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
        return $this->belongsTo(GrowthPost::class, 'post_id');
    }

    public function tenant(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
        return $this->belongsTo(\App\Models\Tenant::class, 'tenant_id');
    }

    public function user(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
        return $this->belongsTo(\App\Models\User::class, 'user_id');
    }

    public function scopeByPlatform($query, string $platform)
    {
        return $query->where('platform', $platform);
    }

    public function scopeForPost($query, int $postId)
    {
        return $query->where('post_id', $postId);
    }

    public function scopeByShareTo($query, string $shareTo)
    {
        return $query->where('shared_to', 'like', "%{$shareTo}%");
    }

    public function isSharedTo(string $destination): bool
    {
        return in_array($destination, $this->shared_to ?? []);
    }

    public function isFromPlatform(string $platform): bool
    {
        return $this->platform === $platform;
    }

    public function crossPostedTo(): array
    {
        return $this->shared_to ?? [];
    }
}