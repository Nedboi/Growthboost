<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class BusinessAIPreference extends Model
{
    protected $table = 'business_ai_preferences';

    protected $fillable = [
        'tenant_id',
        'business_profile_id',
        'voice_tone',
        'creativity_level',
        'formality_level',
        'include_hashtags',
        'include_emoji',
        'optimize_for_engagement',
        'content_language',
        'content_timezone',
        'posting_frequency',
        'target_platforms',
        'content_categories',
        'excluded_words',
        'seo_optimized',
        'social_sharing_enabled',
    ];

    protected $casts = [
        'creativity_level' => 'integer',
        'formality_level' => 'integer',
        'include_hashtags' => 'boolean',
        'include_emoji' => 'boolean',
        'optimize_for_engagement' => 'boolean',
        'posting_frequency' => 'integer',
        'target_platforms' => 'array',
        'content_categories' => 'array',
        'excluded_words' => 'array',
        'seo_optimized' => 'boolean',
        'social_sharing_enabled' => 'boolean',
    ];

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }

    public function businessProfile(): BelongsTo
    {
        return $this->belongsTo(BusinessProfile::class);
    }

    public const VOICE_TONES = [
        'friendly' => 'Friendly',
        'luxury' => 'Luxury',
        'professional' => 'Professional',
        'youthful' => 'Youthful',
        'funny' => 'Funny',
        'minimal' => 'Minimal',
        'premium' => 'Premium',
        'modern' => 'Modern',
        'bold' => 'Bold',
        'playful' => 'Playful',
        'elegant' => 'Elegant',
        'authoritative' => 'Authoritative',
    ];

    public const CONTENT_CATEGORIES = [
        'promotional' => 'Promotional',
        'educational' => 'Educational',
        'entertaining' => 'Entertaining',
        'inspirational' => 'Inspirational',
        'community' => 'Community Building',
        'behind_the_scenes' => 'Behind the Scenes',
        'product_focus' => 'Product Focus',
        'customer_story' => 'Customer Story',
    ];
}
