<?php

namespace App\Models\AI;

use App\Models\Tenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

class ServiceLevelReport extends Model
{
    protected $fillable = [
        'tenant_id',
        'report_date',
        'metrics',
        'marketing_campaigns_completed',
        'seo_articles_completed',
        'social_posts_completed',
        'upsell_campaigns_completed',
        'cross_sell_campaigns_completed',
        'inventory_reviews_completed',
        'supplier_reviews_completed',
        'pricing_reviews_completed',
        'business_reports_completed',
        'revenue_influenced',
        'recommendations_accepted',
        'recommendations_rejected',
        'ai_productivity_score',
    ];

    protected $casts = [
        'report_date' => 'datetime',
        'metrics' => 'array',
        'revenue_influenced' => 'decimal:2',
        'ai_productivity_score' => 'decimal:2',
    ];

    protected static function booted()
    {
        static::creating(function (Model $model) {
            $model->uid = Str::uuid();
        });
    }

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }

    public function scopeForTenant($query, int $tenantId)
    {
        return $query->where('tenant_id', $tenantId);
    }

    public function scopeByDate($query, string $date)
    {
        return $query->whereDate('report_date', $date);
    }

    public function scopeRecent($query, int $days = 30)
    {
        return $query->where('report_date', '>=', now()->subDays($days));
    }

    public function getCompletionRate(): float
    {
        $totalTarget = $this->marketing_campaigns_completed
            + $this->seo_articles_completed
            + $this->social_posts_completed
            + $this->upsell_campaigns_completed
            + $this->cross_sell_campaigns_completed;

        return $totalTarget > 0 ? ($totalTarget / 100) * 100 : 0;
    }
}