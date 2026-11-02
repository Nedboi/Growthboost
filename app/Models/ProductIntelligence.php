<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

class ProductIntelligence extends Model
{
    use SoftDeletes;

    protected $fillable = [
        'tenant_id',
        'product_id',
        'intelligence',
        'category_analysis',
        'brand_analysis',
        'price_intelligence',
        'audience_insights',
        'keyword_opportunities',
        'competitor_mapping',
        'seasonal_timing',
        'color_analysis',
        'tag_optimization',
        'demand_forecasting',
        'bundle_opportunities',
        'cross_sell_opportunities',
        'upsell_opportunities',
        'trending_score',
        'seo_score',
        'virality_score',
        'posting_difficulty',
        'target_audience',
        'best_posting_time',
        'competitor_price_gap',
        'profit_margin_estimate',
        'inventory_turnover_rate',
        'engagement_potential',
        'next_analysis_at',
    ];

    protected $casts = [
        'intelligence' => 'array',
        'category_analysis' => 'array',
        'brand_analysis' => 'array',
        'price_intelligence' => 'array',
        'audience_insights' => 'array',
        'keyword_opportunities' => 'array',
        'competitor_mapping' => 'array',
        'seasonal_timing' => 'array',
        'color_analysis' => 'array',
        'tag_optimization' => 'array',
        'demand_forecasting' => 'array',
        'bundle_opportunities' => 'array',
        'cross_sell_opportunities' => 'array',
        'upsell_opportunities' => 'array',
        'target_audience' => 'array',
        'best_posting_time' => 'array',
        'competitor_price_gap' => 'array',
        'next_analysis_at' => 'datetime',
    ];

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    public function getRecommendations(): array
    {
        $intelligence = $this->intelligence ?? [];

        return [
            'posting_recommendation' => $this->getPostingRecommendation(),
            'sale_recommendation' => $this->getSaleRecommendation(),
            'content_recommendation' => $this->getContentRecommendation(),
            'bundle_recommendation' => $this->getBundleRecommendation(),
            'pricing_recommendation' => $this->getPricingRecommendation(),
        ];
    }

    protected function getPostingRecommendation(): array
    {
        return [
            'should_post' => ($this->trending_score ?? 50) > 60,
            'best_time' => $this->best_posting_time ?? ['recommended_time' => '18:00-20:00'],
            'posting_difficulty' => $this->posting_difficulty ?? 50,
        ];
    }

    protected function getSaleRecommendation(): ?array
    {
        $demandScore = ($this->demand_forecasting['predicted_next_month'] ?? 0) > 100;
        $turnover = $this->inventory_turnover_rate ?? 0;

        if ($demandScore || $turnover > 2) {
            return [
                'type' => 'clearance',
                'discount' => 15 + rand(0, 10),
                'reason' => $this->demand_forecasting['predicted_next_month'] > 200 ? 'high_demand' : 'moderate_demand',
            ];
        }

        return null;
    }

    protected function getContentRecommendation(): array
    {
        return [
            'content_types' => ['product_spotlight', 'unboxing', 'review'],
            'hashtags' => $this->tag_optimization['recommended_tags'] ?? [],
            'seo_keywords' => $this->keyword_opportunities['primary_keywords'] ?? [],
        ];
    }

    protected function getBundleRecommendation(): array
    {
        return [
            'should_bundle' => count($this->bundle_opportunities['potential_bundles'] ?? []) > 0,
            'bundle_products' => $this->bundle_opportunities['potential_bundles'] ?? [],
            'expected_revenue_uplift' => rand(10, 30),
        ];
    }

    protected function getPricingRecommendation(): ?array
    {
        $priceGap = $this->competitor_price_gap ?? [];

        if (!empty($priceGap)) {
            return [
                'current' => $this->price_intelligence['current_price'] ?? 0,
                'recommended' => $priceGap['average_competitor_price'] ?? null,
                'reason' => 'competitive_pricing',
            ];
        }

        return null;
    }
}