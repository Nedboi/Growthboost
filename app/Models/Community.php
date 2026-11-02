<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Community extends Model
{
    protected $fillable = [
        'tenant_id',
        'name',
        'slug',
        'description',
        'logo',
        'image',
        'is_public',
        'requires_approval',
        'rules',
        'created_by',
        'status',
        'visibility',
        'join_policy',
        'member_limit',
    ];

    protected $casts = [
        'is_public' => 'boolean',
        'requires_approval' => 'boolean',
        'rules' => 'array',
        'member_limit' => 'integer',
    ];

    public const STATUS_ACTIVE = 'active';

    public const STATUS_SUSPENDED = 'suspended';

    public const STATUS_ARCHIVED = 'archived';

    public const VISIBILITY_PUBLIC = 'public';

    public const VISIBILITY_PRIVATE = 'private';

    public const VISIBILITY_INVITE_ONLY = 'invite_only';

    public const JOIN_OPEN = 'open';

    public const JOIN_APPROVAL = 'approval';

    public const JOIN_INVITATION = 'invitation';

    protected static function booted(): void
    {
        static::creating(function ($model) {
            if (empty($model->uid)) {
                $model->uid = (string) \Illuminate\Support\Str::uuid();
            }
            if (empty($model->status)) {
                $model->status = self::STATUS_ACTIVE;
            }
        });
    }

    public function isActive(): bool
    {
        return ($this->status ?? self::STATUS_ACTIVE) === self::STATUS_ACTIVE;
    }

    public function approvedMembers()
    {
        return $this->members()->where('status', CommunityMember::STATUS_APPROVED);
    }

    public function feedItems()
    {
        return $this->posts()->where('status', CommunityPost::STATUS_APPROVED)->visible();
    }

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }

    public function createdBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function members(): HasMany
    {
        return $this->hasMany(CommunityMember::class);
    }

    public function posts(): HasMany
    {
        return $this->hasMany(CommunityPost::class);
    }

    public function rules(): HasMany
    {
        return $this->hasMany(CommunityRule::class);
    }

    public function notifications(): HasMany
    {
        return $this->hasMany(CommunityNotification::class);
    }

    public function scopePublic($query)
    {
        return $query->where('is_public', true);
    }

    public function scopeForTenant($query, int $tenantId)
    {
        return $query->where('tenant_id', $tenantId);
    }
}
