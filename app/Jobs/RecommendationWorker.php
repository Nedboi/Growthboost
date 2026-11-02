<?php

namespace App\Jobs;

use App\Models\Tenant;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

class RecommendationWorker implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public $tries = 3;

    public function __construct(
        public readonly Tenant $tenant
    ) {}

    public function handle(): void
    {
        if (!$this->tenant->business_profiles()->exists()) {
            return;
        }

        $profile = $this->tenant->businessProfiles()->first();

        $recommendations = [
            'product_recommendations' => $this->generateProductRecommendations($profile),
            'content_recommendations' => $this->generateContentRecommendations($profile),
            'marketing_recommendations' => $this->generateMarketingRecommendations($profile),
            'generated_at' => now()->toIso8601String(),
        ];

        $profile->update([
            'content_strategy' => array_merge(
                $profile->content_strategy ?? [],
                ['recommendations' => $recommendations]
            ),
        ]);
    }

    protected function generateProductRecommendations($profile): array
    {
        $industryProducts = [
            'supermarket' => ['fresh produce', 'organic snacks', 'local products'],
            'restaurant' => ['signature dishes', 'seasonal menus', 'signature drinks'],
            'boutique' => ['new arrivals', 'limited editions', 'best sellers'],
            'pharmacy' => ['health products', 'wellness items', 'seasonal remedies'],
            'electronics' => ['new gadgets', 'accessories', 'upgrade deals'],
            'fashion' => ['trending items', 'seasonal collections', 'new arrivals'],
            'beauty' => ['skincare sets', 'makeup tutorials', 'gift sets'],
            'furniture' => ['living room collections', 'bedroom sets', 'outdoor furniture'],
            'services' => ['service packages', 'consultation sessions', 'support plans'],
        ];

        $type = $profile->business_type ?? 'services';
        $products = $industryProducts[$type] ?? ['featured products', 'popular items', 'new arrivals'];

        return array_map(function ($product) use ($profile) {
            return [
                'name' => $product,
                'reason' => "High demand for {$product} in {$profile->business_type} industry",
                'priority' => 'high',
            ];
        }, $products);
    }

    protected function generateContentRecommendations($profile): array
    {
        return [
            ['type' => 'how-to', 'topic' => 'Getting started guide', 'format' => 'video', 'priority' => 'high'],
            ['type' => 'faq', 'topic' => 'Common questions answered', 'format' => 'blog', 'priority' => 'medium'],
            ['type' => 'testimonial', 'topic' => 'Customer success stories', 'format' => 'carousel', 'priority' => 'high'],
        ];
    }

    protected function generateMarketingRecommendations($profile): array
    {
        return [
            ['channel' => 'social', 'strategy' => 'Daily engaging content', 'estimated_roi' => '15%'],
            ['channel' => 'email', 'strategy' => 'Weekly newsletter', 'estimated_roi' => '20%'],
            ['channel' => 'ads', 'strategy' => 'Targeted Facebook/Google ads', 'estimated_roi' => '25%'],
        ];
    }
}