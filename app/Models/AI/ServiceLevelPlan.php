<?php

namespace App\Models\AI;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

class ServiceLevelPlan extends Model
{
    protected $fillable = [
        'name',
        'slug',
        'description',
        'activities',
        'marketing_campaigns',
        'seo_articles',
        'social_posts',
        'upsell_campaigns',
        'cross_sell_campaigns',
        'inventory_reviews',
        'supplier_reviews',
        'pricing_reviews',
        'business_reports',
        'strategy_reviews',
        'bi_reports',
        'dead_stock_reviews',
        'customer_retention_campaigns',
        'is_active',
    ];

    protected $casts = [
        'activities' => 'array',
        'is_active' => 'boolean',
    ];

    protected static function booted()
    {
        static::creating(function (Model $model) {
            $model->slug = Str::slug($model->name);
        });
    }

    public function scopeActive($query)
    {
        return $query->where('is_active', true);
    }

    public function scopeBySlug($query, string $slug)
    {
        return $query->where('slug', $slug);
    }

    public function getActivityTarget(string $activityType): int
    {
        $field = $activityType . '_count';
        return $this->{$field} ?? 0;
    }

    public function getActivities(): array
    {
        return [
            'marketing_campaigns' => $this->marketing_campaigns,
            'seo_articles' => $this->seo_articles,
            'social_posts' => $this->social_posts,
            'upsell_campaigns' => $this->upsell_campaigns,
            'cross_sell_campaigns' => $this->cross_sell_campaigns,
            'inventory_reviews' => $this->inventory_reviews,
            'supplier_reviews' => $this->supplier_reviews,
            'pricing_reviews' => $this->pricing_reviews,
            'business_reports' => $this->business_reports,
            'strategy_reviews' => $this->strategy_reviews,
            'bi_reports' => $this->bi_reports,
            'dead_stock_reviews' => $this->dead_stock_reviews,
            'customer_retention_campaigns' => $this->customer_retention_campaigns,
        ];
    }
}