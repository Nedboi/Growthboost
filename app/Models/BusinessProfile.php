<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;

class BusinessProfile extends Model
{
    use SoftDeletes;

    protected $fillable = [
        'tenant_id',
        'business_name',
        'business_description',
        'business_type',
        'industry',
        'logo_path',
        'target_audiences',
        'business_goals',
        'brand_personality',
        'brand_voice',
        'ai_preferences',
        'delivery_available',
        'delivery_radius',
        'physical_store',
        'online_only',
        'timezone',
        'locale',
        'competitor_profiles',
        'hashtag_library',
        'content_strategy',
        'health_score',
        'profile_completed_at',
    ];

    protected $casts = [
        'target_audiences' => 'array',
        'business_goals' => 'array',
        'brand_personality' => 'array',
        'ai_preferences' => 'array',
        'competitor_profiles' => 'array',
        'hashtag_library' => 'array',
        'content_strategy' => 'array',
        'delivery_available' => 'boolean',
        'physical_store' => 'boolean',
        'online_only' => 'boolean',
        'profile_completed_at' => 'datetime',
        'health_score' => 'integer',
    ];

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }

    public function goals(): HasMany
    {
        return $this->hasMany(BusinessGoal::class);
    }

    public function locations(): HasMany
    {
        return $this->hasMany(BusinessLocation::class);
    }

    public function socialAccounts(): HasMany
    {
        return $this->hasMany(BusinessSocialAccount::class);
    }

    public function contactSettings(): HasOne
    {
        return $this->hasOne(TenantContactSettings::class, 'tenant_id', 'tenant_id');
    }

    public function whatsappSettings(): HasOne
    {
        return $this->hasOne(TenantWhatsappSettings::class, 'tenant_id', 'tenant_id');
    }

    public function brandProfile(): HasOne
    {
        return $this->hasOne(TenantBrandProfile::class, 'tenant_id', 'tenant_id');
    }

    public function aiPreferences(): HasOne
    {
        return $this->hasOne(BusinessAIPreference::class, 'business_profile_id', 'id');
    }

    public function onboardingProgress(): HasOne
    {
        return $this->hasOne(TenantOnboardingProgress::class, 'tenant_id', 'tenant_id');
    }

    public function isComplete(): bool
    {
        return $this->profile_completed_at !== null;
    }
}
