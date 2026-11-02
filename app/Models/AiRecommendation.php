<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AiRecommendation extends Model
{
    use SoftDeletes;

    protected $fillable = [
        'tenant_id',
        'product_id',
        'campaign_id',
        'recommendation_type',
        'before_data',
        'after_data',
        'seo_score',
        'smo_score',
        'visibility_score',
        'engagement_score',
        'reason',
        'expected_benefit',
        'status',
        'applied_at',
        'rejected_at',
        'merchant_notes',
    ];

    protected $casts = [
        'before_data' => 'array',
        'after_data' => 'array',
        'expected_benefit' => 'array',
        'seo_score' => 'decimal:2',
        'smo_score' => 'decimal:2',
        'visibility_score' => 'decimal:2',
        'engagement_score' => 'decimal:2',
        'applied_at' => 'datetime',
        'rejected_at' => 'datetime',
    ];

    const STATUS_PENDING = 'pending';
    const STATUS_ACCEPTED = 'accepted';
    const STATUS_REJECTED = 'rejected';
    const STATUS_APPLIED = 'applied';

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    public function campaign(): BelongsTo
    {
        return $this->belongsTo(JointCampaign::class);
    }

    public function apply(): void
    {
        $this->update([
            'status' => self::STATUS_APPLIED,
            'applied_at' => now(),
        ]);
    }

    public function reject(?string $notes = null): void
    {
        $this->update([
            'status' => self::STATUS_REJECTED,
            'rejected_at' => now(),
            'merchant_notes' => $notes,
        ]);
    }
}