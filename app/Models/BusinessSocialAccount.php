<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class BusinessSocialAccount extends Model
{
    protected $fillable = [
        'tenant_id',
        'business_profile_id',
        'platform',
        'account_name',
        'username',
        'account_id',
        'access_token',
        'refresh_token',
        'token_expires_at',
        'is_connected',
        'is_verified',
        'profile_image_url',
        'profile_url',
        'permissions',
    ];

    protected $casts = [
        'token_expires_at' => 'datetime',
        'is_connected' => 'boolean',
        'is_verified' => 'boolean',
        'permissions' => 'array',
    ];

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }

    public function businessProfile(): BelongsTo
    {
        return $this->belongsTo(BusinessProfile::class);
    }

    public const PLATFORMS = [
        'whatsapp' => 'WhatsApp Business',
        'instagram' => 'Instagram',
        'facebook' => 'Facebook',
        'tiktok' => 'TikTok',
        'google' => 'Google Business Profile',
        'website' => 'Website',
    ];
}