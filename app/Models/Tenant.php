<?php

namespace App\Models;

use App\Enums\PostStatus;
use App\Models\AI\AiAnalysisLog;
use App\Models\AI\AiContentOptimization;
use App\Models\AI\AiCustomerSegment;
use App\Models\AI\AiEvent;
use App\Models\AI\AiExecutionLog;
use App\Models\AI\AiExperimentResult;
use App\Models\AI\AiKnowledgeVault;
use App\Models\AI\AiLearningRecord;
use App\Models\AI\AiMemoryBank;
use App\Models\AI\AiMemoryEntry;
use App\Models\AI\AiOpportunity;
use App\Models\AI\AiPerformanceMetric;
use App\Models\AI\AiProductInsight;
use App\Models\AI\AiRecommendation;
use App\Models\AI\AiWorkerRun;
use App\Models\AI\ContentIntent;
use App\Models\AI\ContentPerformance;
use App\Models\AI\DigitalAsset;
use App\Models\AI\ScheduledContent;
use App\Models\AI\ServiceLevelActivityLog;
use App\Models\AI\ServiceLevelReport;
use App\Models\AI\ServiceLevelTarget;
use App\Models\AI\TenantSlePreferences;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasManyThrough;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Str;

class Tenant extends Model
{
    use HasFactory, SoftDeletes;

    /**
     * @property int $id
     * @property string $company_name
     * @property string $subdomain
     * @property string $domain
     * @property \Illuminate\Support\Carbon|null $trial_ends_at
     * @property \Illuminate\Support\Carbon|null $subscription_ends_at
     */

    protected static function booted()
    {
        static::creating(function (Model $model) {
            $model->uid = Str::uuid();
        });
    }

    protected $fillable = [
        'company_name',
        'subdomain',
        'domain',
        'logo_path',
        'primary_color',
        'secondary_color',
        'timezone',
        'locale',
        'settings',
        'trial_ends_at',
        'subscription_ends_at',
    ];

    protected $casts = [
        'settings' => 'array',
        'trial_ends_at' => 'datetime',
        'subscription_ends_at' => 'datetime',
    ];

    public function users(): HasMany
    {
        return $this->hasMany(User::class);
    }

    public function businessProfiles(): HasMany
    {
        return $this->hasMany(BusinessProfile::class);
    }

    public function business_profiles(): HasMany
    {
        return $this->businessProfiles();
    }

    public function onboardingProgress(): HasOne
    {
        return $this->hasOne(TenantOnboardingProgress::class);
    }

    public function whatsappSettings(): HasOne
    {
        return $this->hasOne(TenantWhatsappSettings::class);
    }

    /** All connected WhatsApp numbers (multi-number ready). */
    public function whatsappConnections(): HasMany
    {
        return $this->hasMany(TenantWhatsappSettings::class);
    }

    /** WhatsApp conversation threads across all of this tenant's numbers. */
    public function whatsappConversations(): HasMany
    {
        return $this->hasMany(WhatsappConversation::class);
    }

    public function contactSettings(): HasOne
    {
        return $this->hasOne(TenantContactSettings::class);
    }

    public function brandProfile(): HasOne
    {
        return $this->hasOne(TenantBrandProfile::class);
    }

    public function whatsappContacts(): HasMany
    {
        return $this->hasMany(TenantWhatsappContact::class);
    }

    public function notificationPreferences(): HasOne
    {
        return $this->hasOne(NotificationPreferences::class);
    }

    public function socialAccounts(): HasManyThrough
    {
        return $this->hasManyThrough(
            SocialAccount::class,
            User::class,
            'tenant_id',
            'user_id',
            'id',
            'id'
        );
    }

    public function socialPosts(): HasMany
    {
        return $this->hasMany(SocialPost::class);
    }

    public function subscriptions(): HasMany
    {
        return $this->hasMany(TenantSubscription::class);
    }

    public function runningSubscription(): HasMany
    {
        return $this->subscriptions()->running();
    }

    public function usageLimits(): HasMany
    {
        return $this->hasMany(UsageLimit::class);
    }

    public function connectedWebsites(): HasMany
    {
        return $this->hasMany(ConnectedWebsite::class);
    }

    public function contents(): HasMany
    {
        return $this->hasMany(Content::class);
    }

    public function communities(): HasMany
    {
        return $this->hasMany(Community::class);
    }

    public function isOnTrial(): bool
    {
        return $this->trial_ends_at && $this->trial_ends_at->isFuture();
    }

    public function hasActiveSubscription(): bool
    {
        return $this->subscription_ends_at && $this->subscription_ends_at->isFuture();
    }

    public function getCurrentPlanAttribute()
    {
        return $this->subscriptions()->running()->first()?->plan;
    }

    public function aiMemoryBank(): HasMany
    {
        return $this->hasMany(AiMemoryBank::class);
    }

    public function aiKnowledgeVaults(): HasMany
    {
        return $this->hasMany(AiKnowledgeVault::class);
    }

    public function aiEvents(): HasMany
    {
        return $this->hasMany(AiEvent::class);
    }

    public function aiExecutionLogs(): HasMany
    {
        return $this->hasMany(AiExecutionLog::class);
    }

    public function aiRecommendations(): HasMany
    {
        return $this->hasMany(AiRecommendation::class);
    }

    public function aiAnalysisLogs(): HasMany
    {
        return $this->hasMany(AiAnalysisLog::class);
    }

    public function scheduledContents(): HasMany
    {
        return $this->hasMany(ScheduledContent::class);
    }

    public function contentPerformances(): HasMany
    {
        return $this->hasMany(ContentPerformance::class);
    }

    public function digitalAssets(): HasMany
    {
        return $this->hasMany(DigitalAsset::class);
    }

    public function contentIntents(): HasMany
    {
        return $this->hasMany(ContentIntent::class);
    }

    public function slePreferences(): HasMany
    {
        return $this->hasMany(TenantSlePreferences::class);
    }

    public function serviceLevelTargets(): HasMany
    {
        return $this->hasMany(ServiceLevelTarget::class);
    }

    public function serviceLevelActivityLogs(): HasMany
    {
        return $this->hasMany(ServiceLevelActivityLog::class);
    }

    public function serviceLevelReports(): HasMany
    {
        return $this->hasMany(ServiceLevelReport::class);
    }

    public function aiOpportunities(): HasMany
    {
        return $this->hasMany(AiOpportunity::class);
    }

    public function aiWorkerRuns(): HasMany
    {
        return $this->hasMany(AiWorkerRun::class);
    }

    public function aiCustomerSegments(): HasMany
    {
        return $this->hasMany(AiCustomerSegment::class);
    }

    public function aiProductInsights(): HasMany
    {
        return $this->hasMany(AiProductInsight::class);
    }

    public function aiContentOptimizations(): HasMany
    {
        return $this->hasMany(AiContentOptimization::class);
    }

    public function aiPerformanceMetrics(): HasMany
    {
        return $this->hasMany(AiPerformanceMetric::class);
    }

    public function aiLearningRecords(): HasMany
    {
        return $this->hasMany(AiLearningRecord::class);
    }

    public function aiMemoryEntries(): HasMany
    {
        return $this->hasMany(AiMemoryEntry::class);
    }

    public function aiExperimentResults(): HasMany
    {
        return $this->hasMany(AiExperimentResult::class);
    }

    public function getSlePreferencesAttribute(): TenantSlePreferences
    {
        return $this->slePreferences()->firstOrNew(['tenant_id' => $this->id]);
    }

    public function getAiMemoryAttribute(): AiMemoryBank
    {
        return $this->aiMemoryBank()->firstOrNew(['tenant_id' => $this->id]);
    }

    public function getHealthScoreAttribute(): int
    {
        $score = 0;

        // Guard: contents table may not have tenant_id in base installs
        try {
            $contentCount = \Illuminate\Support\Facades\Schema::hasColumn('contents', 'tenant_id')
                ? $this->contents()->count()
                : 0;
            $score += $contentCount * 2;
        } catch (\Throwable $e) {
            $contentCount = 0;
        }

        $postCount = $this->socialPosts()->where('status', strval(PostStatus::SUCCESS->value))->count();
        $score += $postCount * 3;

        try {
            $performance = $this->contentPerformances()->sum('engagement_score');
            $score += $performance / 10;
        } catch (\Throwable $e) {
            // ignore performance errors
        }

        $score = min(100, $score);

        return (int) $score;
    }
}
