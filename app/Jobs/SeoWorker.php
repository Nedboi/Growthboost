<?php

namespace App\Jobs;

use App\Models\Tenant;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

class SeoWorker implements ShouldQueue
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

        $seoData = [
            'primary_keywords' => $this->identifyPrimaryKeywords($profile),
            'onPageOptimization' => $this->analyzeOnPageOptimization($profile),
            'technicalAudit' => $this->performTechnicalAudit($profile),
            'contentRecommendations' => $this->getContentRecommendations($profile),
            'generated_at' => now()->toIso8601String(),
        ];
    }

    protected function identifyPrimaryKeywords($profile): array
    {
        $industryKeywords = [
            'supermarket' => ['grocery shopping', 'fresh produce', 'market online'],
            'restaurant' => ['restaurant near me', 'best restaurant', 'order food online'],
            'boutique' => ['luxury boutique', 'designer fashion', 'unique finds'],
            'pharmacy' => ['pharmacy open now', 'prescription delivery', 'over the counter meds'],
            'electronics' => ['electronics sale', 'buy gadgets online', 'tech deals'],
            'fashion' => ['fashion boutique', 'stylish clothes', 'trending fashion'],
            'beauty' => ['beauty products', 'skincare routine', 'makeup tutorials'],
            'furniture' => ['furniture store', 'home decor', 'buy furniture online'],
            'services' => ['best services', 'professional services', 'service providers'],
        ];

        $type = $profile->business_type ?? 'services';
        return $industryKeywords[$type] ?? ['business services', 'growth solutions'];
    }

    protected function analyzeOnPageOptimization($profile): array
    {
        return [
            'title_tag_optimization' => true,
            'meta_description' => $this->generateMetaDescription($profile),
            'heading_structure' => 'proper-h1-h2-tags',
            'image_alt_text' => true,
            'internal_linking' => true,
        ];
    }

    protected function performTechnicalAudit($profile): array
    {
        return [
            'mobile_friendly' => true,
            'page_speed' => 85,
            'ssl_security' => true,
            'structured_data' => true,
            'crawlability' => true,
        ];
    }

    protected function getContentRecommendations($profile): array
    {
        return [
            'blog_topics' => ['Business Tips', 'Industry Trends', 'Customer Success Stories'],
            'page_content' => ['About Us', 'Services', 'Testimonials', 'FAQ'],
            'content_gap' => ['Beginner Guides', 'Comparison Articles'],
        ];
    }

    protected function generateMetaDescription($profile): string
    {
        return "Welcome to {$profile->business_name}. {$profile->business_description}. Discover our services and grow your business with us.";
    }
}