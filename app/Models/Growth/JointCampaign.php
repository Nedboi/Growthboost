<?php

namespace App\Models\Growth;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

class JointCampaign extends Model
{
    use SoftDeletes;

    protected $fillable = [
        'title',
        'description',
        'campaign_type',
        'industry',
        'budget_per_business',
        'minimum_businesses',
        'maximum_businesses',
        'campaign_status',
        'platforms',
        'content_templates',
        'schedule',
        'success_criteria',
        'currency',
        'created_by',
    ];

    protected $casts = [
        'budget_per_business' => 'decimal:2',
        'platforms' => 'array',
        'content_templates' => 'array',
        'schedule' => 'array',
        'minimum_businesses' => 'integer',
        'maximum_businesses' => 'integer',
    ];

    const TYPE_AUDIENCE_EXCHANGE = 'audience_exchange';
    const TYPE_CROSS_PROMOTION = 'cross_promotion';
    const TYPE_BUNDLE = 'bundle';
    const TYPE_AFFILIATE = 'affiliate';
    const TYPE_JOINT_MARKETING = 'joint_marketing';
    const TYPE_CO_BRANDED = 'co_branded';

    const STATUS_PENDING = 'pending';
    const STATUS_FUNDING = 'funding';
    const STATUS_RUNNING = 'running';
    const STATUS_COMPLETED = 'completed';
    const STATUS_CANCELLED = 'cancelled';
    const STATUS_FAILED = 'failed';

    const CURRENCY_USD = 'USD';
    const CURRENCY_EUR = 'EUR';
    const CURRENCY_NGN = 'NGN';
    const CURRENCY_GHS = 'GHS';

    protected static function booted(): void
    {
        static::creating(function (Model $model) {
            $model->uid = Str::uuid();
        });
    }

    public function createdBy(): BelongsTo
    {
        return $this->belongsTo(\App\Models\User::class, 'created_by');
    }

    public function members(): HasMany
    {
        return $this->hasMany(JointCampaignMember::class, 'campaign_id');
    }

    public function payments(): HasMany
    {
        return $this->hasMany(CampaignPayment::class, 'campaign_id');
    }

    public function scopeByIndustry($query, string $industry)
    {
        return $query->where('industry', $industry);
    }

    public function scopeByStatus($query, string $status)
    {
        return $query->where('campaign_status', $status);
    }

    public function scopeByArtistType($query, string $type)
    {
        return $query->where('campaign_type', $type);
    }

    public function isPending(): bool
    {
        return $this->campaign_status === self::STATUS_PENDING;
    }

    public function isFunding(): bool
    {
        return $this->campaign_status === self::STATUS_FUNDING;
    }

    public function isRunning(): bool
    {
        return $this->campaign_status === self::STATUS_RUNNING;
    }

    public function isCompleted(): bool
    {
        return $this->campaign_status === self::STATUS_COMPLETED ||
               $this->campaign_status === self::STATUS_CANCELLED;
    }

    public function isFunded(): bool
    {
        $totalMembers = $this->members()->count();
        $paidMembers = $this->members()->where('payment_status', 'paid')->count();
        
        return $totalMembers >= $this->minimum_businesses && $paidMembers === $totalMembers;
    }

    public function getTotalContributions(): float
    {
        return $this->members()->sum('contribution_amount');
    }

    public function getTotalRequired(): float
    {
        return $this->minimum_businesses * $this->budget_per_business;
    }

    public function getFundingProgress(): float
    {
        $total = $this->getTotalContributions();
        $required = $this->getTotalRequired();
        
        if ($required === 0) {
            return 0;
        }
        
        return min(100, ($total / $required) * 100);
    }
}