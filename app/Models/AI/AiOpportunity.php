<?php

namespace App\Models\AI;

use App\Models\Tenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Support\Str;

class AiOpportunity extends Model
{
    use HasFactory;

    protected $fillable = [
        'tenant_id',
        'type',
        'priority',
        'confidence',
        'title',
        'description',
        'reason',
        'recommended_action',
        'estimated_impact',
        'status',
        'applied_at',
        'dismissed_at',
        'expires_at',
    ];

    protected $casts = [
        'priority' => 'integer',
        'confidence' => 'decimal:4',
        'estimated_impact' => 'decimal:10:2',
        'recommended_action' => 'array',
        'applied_at' => 'datetime',
        'dismissed_at' => 'datetime',
        'expires_at' => 'datetime',
    ];

    protected static function booted()
    {
        static::creating(function (Model $model) {
            $model->uid = Str::uuid();
        });
    }

    const TYPE_CUSTOMER_OPPORTUNITY = 'customer_opportunity';
    const TYPE_PRODUCT_OPPORTUNITY = 'product_opportunity';
    const TYPE_CONTENT_OPPORTUNITY = 'content_opportunity';
    const TYPE_SEO_OPPORTUNITY = 'seo_opportunity';
    const TYPE_CROSS_SELL_OPPORTUNITY = 'cross_sell_opportunity';
    const TYPE_UPSELL_OPPORTUNITY = 'upsell_opportunity';
    const TYPE_RETENTION_OPPORTUNITY = 'retention_opportunity';
    const TYPE_INVENTORY_OPPORTUNITY = 'inventory_opportunity';
    const TYPE_CAMPAIGN_OPPORTUNITY = 'campaign_opportunity';
    const TYPE_SOCIAL_OPPORTUNITY = 'social_opportunity';

    const STATUS_PENDING = 'pending';
    const STATUS_APPROVED = 'approved';
    const STATUS_REJECTED = 'rejected';
    const STATUS_EXECUTING = 'executing';
    const STATUS_COMPLETED = 'completed';
    const STATUS_FAILED = 'failed';
    const STATUS_DISMISSED = 'dismissed';

    const PRIORITY_LOW = 1;
    const PRIORITY_MEDIUM = 2;
    const PRIORITY_HIGH = 3;
    const PRIORITY_CRITICAL = 4;

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }

    public function scopeForTenant($query, int $tenantId)
    {
        return $query->where('tenant_id', $tenantId);
    }

    public function scopeByStatus($query, string $status)
    {
        return $query->where('status', $status);
    }

    public function scopeByType($query, string $type)
    {
        return $query->where('type', $type);
    }

    public function scopeByPriority($query, string $direction = 'desc')
    {
        return $query->orderBy('priority', $direction);
    }

    public function pending(): self
    {
        return $this->where('status', self::STATUS_PENDING);
    }

    public function approve(): void
    {
        $this->update(['status' => self::STATUS_APPROVED, 'applied_at' => now()]);
    }

    public function dismiss(): void
    {
        $this->update(['status' => self::STATUS_DISMISSED, 'dismissed_at' => now()]);
    }

    public function isExpired(): bool
    {
        return $this->expires_at && $this->expires_at->isPast();
    }
}