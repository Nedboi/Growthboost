<?php

namespace App\Models\AI;

use App\Models\Content;
use App\Models\SocialPost;
use App\Models\Tenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Support\Str;

class AiContentOptimization extends Model
{
    use HasFactory;

    protected $fillable = [
        'tenant_id',
        'content_id',
        'social_post_id',
        'platform',
        'original_content',
        'optimized_content',
        'optimization_score',
        'recommendations',
        'platform_specific',
        'status',
        'applied_at',
    ];

    protected $casts = [
        'optimization_score' => 'decimal:5:2',
        'recommendations' => 'array',
        'platform_specific' => 'array',
        'applied_at' => 'datetime',
    ];

    protected static function booted()
    {
        static::creating(function (Model $model) {
            $model->uid = Str::uuid();
        });
    }

    const PLATFORM_INSTAGRAM = 'instagram';
    const PLATFORM_FACEBOOK = 'facebook';
    const PLATFORM_TIKTOK = 'tiktok';
    const PLATFORM_WHATSAPP = 'whatsapp';
    const PLATFORM_GOOGLE = 'google';
    const PLATFORM_PINTEREST = 'pinterest';

    const STATUS_PENDING = 'pending';
    const STATUS_APPROVED = 'approved';
    const STATUS_REJECTED = 'rejected';
    const STATUS_APPLIED = 'applied';

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }

    public function content(): BelongsTo
    {
        return $this->belongsTo(Content::class);
    }

    public function socialPost(): BelongsTo
    {
        return $this->belongsTo(SocialPost::class);
    }

    public function scopeForTenant($query, int $tenantId)
    {
        return $query->where('tenant_id', $tenantId);
    }

    public function scopeByPlatform($query, string $platform)
    {
        return $query->where('platform', $platform);
    }

    public function scopePending($query)
    {
        return $query->where('status', self::STATUS_PENDING);
    }

    public function scopeApproved($query)
    {
        return $query->where('status', self::STATUS_APPROVED);
    }

    public function apply(): void
    {
        $this->update(['status' => self::STATUS_APPLIED, 'applied_at' => now()]);
    }
}