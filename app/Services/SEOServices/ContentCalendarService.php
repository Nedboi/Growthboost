<?php

namespace App\Services\SEOServices;

use App\Models\Content;
use App\Models\Tenant;
use Illuminate\Support\Collection;
use Carbon\Carbon;

class ContentCalendarService
{
    protected SeoOptimizationService $seoService;

    public function __construct(SeoOptimizationService $seoService)
    {
        $this->seoService = $seoService;
    }

    public function generateOptimizedCalendar(Tenant $tenant, int $months = 3, array $topics = []): Collection
    {
        $calendar = collect();
        $startDate = Carbon::now()->startOfDay();
        
        $defaultTopics = $this->getDefaultTopics();
        $topics = empty($topics) ? $defaultTopics : $topics;

        for ($month = 0; $month < $months; $month++) {
            $monthDate = $startDate->copy()->addMonths($month);
            $weeksInMonth = 4;

            for ($week = 0; $week < $weeksInMonth; $week++) {
                $contentItems = $this->generateWeekContent(
                    $tenant,
                    $monthDate,
                    $week,
                    $topics,
                    $month
                );
                
                $calendar = $calendar->merge($contentItems);
            }
        }

        return $calendar->sortBy('scheduled_at');
    }

    protected function getDefaultTopics(): array
    {
        return [
            'SEO Optimization Strategies',
            'Social Media Marketing Tips',
            'Content Marketing Best Practices',
            'Email Marketing Campaigns',
            'E-commerce Product Launch',
            'Customer Retention Strategies',
            'Digital Marketing Trends 2024',
            'Conversion Rate Optimization',
            'Brand Awareness Campaigns',
            'Lead Generation Techniques',
        ];
    }

    protected function generateWeekContent(
        Tenant $tenant,
        Carbon $monthDate,
        int $week,
        array $topics,
        int $monthOffset
    ): Collection {
        $contentItems = collect();
        $topicIndex = ($monthOffset * 4 + $week) % count($topics);
        $baseTopic = $topics[$topicIndex];

        $contentTypes = [
            'blog' => $this->generateBlogPost($tenant, $baseTopic, $monthDate, $week),
            'social' => $this->generateSocialPosts($tenant, $baseTopic, $monthDate, $week),
            'product' => $this->generateProductContent($tenant, $baseTopic, $monthDate, $week),
        ];

        foreach ($contentTypes as $type => $items) {
            $contentItems = $contentItems->merge($items);
        }

        return $contentItems;
    }

    protected function generateBlogPost(
        Tenant $tenant,
        string $topic,
        Carbon $monthDate,
        int $week
    ): Collection {
        $content = collect();
        
        $keywords = $this->seoService->extractKeywords($topic, 8);
        $keywordCluster = $this->seoService->generateKeywordCluster($keywords[0]['keyword'] ?? $topic, 15);
        
        $scheduledDate = $monthDate->copy()->startOfMonth()->addWeeks($week)->day(15)->setTime(10, 0);
        
        $content->push([
            'title' => $topic,
            'type' => 'blog',
            'content' => $this->generateBlogContent($topic, $keywords),
            'excerpt' => $this->generateBlogExcerpt($topic, $keywords),
            'scheduled_at' => $scheduledDate->toDateTimeString(),
            'keywords' => $keywordCluster->pluck('keyword')->toArray(),
            'seo_optimization' => [
                'title' => $this->seoService->generateSeoTitle($topic, $keywords->toArray()),
                'meta_description' => $this->seoService->generateMetaDescription($topic, $keywords->toArray()),
                'focus_keyword' => $keywordCluster->first(),
            ],
            'platforms' => ['wordpress', 'linkedin', 'twitter'],
        ]);

        return $content;
    }

    protected function generateSocialPosts(
        Tenant $tenant,
        string $topic,
        Carbon $monthDate,
        int $week
    ): Collection {
        $posts = collect();
        
        $platforms = ['facebook', 'instagram', 'twitter', 'linkedin'];
        $postDates = $this->getSocialPostDates($monthDate, $week);

        foreach ($platforms as $index => $platform) {
            $keywords = $this->seoService->extractKeywords($topic, 5);
            $hashtags = $this->generateHashtags($topic, $keywords);
            
            $posts->push([
                'title' => $this->generateSocialTitle($topic, $platform),
                'type' => 'social',
                'content' => $this->generateSocialContent($topic, $platform),
                'scheduled_at' => $postDates[$index] ?? now()->addHours($index * 4)->toDateTimeString(),
                'hashtags' => $hashtags,
                'platform' => $platform,
                'keywords' => $keywords,
            ]);
        }

        return $posts;
    }

    protected function generateProductContent(
        Tenant $tenant,
        string $topic,
        Carbon $monthDate,
        int $week
    ): Collection {
        $content = collect();
        
        $scheduledDate = $monthDate->copy()->startOfMonth()->addWeeks($week)->day(20)->setTime(14, 0);
        
        $content->push([
            'title' => 'Product: ' . $topic,
            'type' => 'product',
            'content' => $this->generateProductDescription($topic),
            'excerpt' => 'Discover our solution for ' . $topic,
            'scheduled_at' => $scheduledDate->toDateTimeString(),
            'price' => '$99.99',
            'categories' => ['Marketing', 'Digital'],
            'keywords' => $this->seoService->extractKeywords($topic, 10),
            'platforms' => ['woocommerce', 'wordpress'],
        ]);

        return $content;
    }

    protected function getSocialPostDates(Carbon $monthDate, int $week): array
    {
        $dates = [];
        $baseDate = $monthDate->copy()->startOfMonth()->addWeeks($week);
        
        $times = [
            '09:00:00',
            '12:00:00',
            '15:00:00',
            '18:00:00',
        ];

        foreach ($times as $time) {
            $dates[] = $baseDate->copy()->setTimeFromTimeString($time)->toDateTimeString();
        }

        return $dates;
    }

    protected function generateBlogContent(string $topic, Collection $keywords): string
    {
        $keywordString = implode(', ', $keywords->pluck('keyword')->toArray());
        
        return <<<HTML
<h1>{$topic}</h1>

<p>In today's competitive digital landscape, {$topic} has become essential for business success. This comprehensive guide will walk you through the best practices and strategies.</p>

<h2>Introduction</h2>
<p>Understanding {$topic} is crucial for any modern business looking to grow its online presence and reach new customers.</p>

<h2>Key Benefits</h2>
<ul>
<li>Improved search engine visibility</li>
<li>Increased organic traffic</li>
<li>Better customer engagement</li>
<li>Higher conversion rates</li>
</ul>

<h2>Implementation Strategies</h2>
<p>Effective {$topic} requires a strategic approach. Here are the key steps:</p>
<ol>
<li>Research relevant keywords like: {$keywordString}</li>
<li>Create valuable, original content</li>
<li>Optimize for user experience</li>
<li>Build quality backlinks</li>
</ol>

<h2>Conclusion</h2>
<p>By implementing these {$topic} strategies, you can significantly improve your digital marketing efforts and drive sustainable growth.</p>

<p>Ready to take your business to the next level? Start implementing these strategies today!</p>
HTML;
    }

    protected function generateBlogExcerpt(string $topic, Collection $keywords): string
    {
        $keywordString = implode(', ', $keywords->pluck('keyword')->take(3)->toArray());
        return "Learn expert tips on {$topic} with keywords: {$keywordString}. Discover proven strategies for business growth.";
    }

    protected function generateSocialContent(string $topic, string $platform): string
    {
        $templates = [
            'facebook' => "🚀 {$topic} - The secret to growing your business in 2024! Ready to transform your digital presence? #BusinessGrowth #MarketingTips",
            'instagram' => "✨ {$topic} transformed our business! Swipe to see how we grew 300% in 3 months. 💼📈 #EntrepreneurLife #DigitalMarketing",
            'twitter' => "{$topic} tip: Focus on quality content + consistent posting = growth. RT if you agree! #Marketing #GrowthHacking",
            'linkedin' => "Industry insight: {$topic} is reshaping how businesses connect with customers. Here's what you need to know: [thread] #BusinessStrategy #Leadership",
        ];

        return $templates[$platform] ?? "Check out our latest insights on {$topic}! #BusinessGrowth";
    }

    protected function generateSocialTitle(string $topic, string $platform): string
    {
        $titles = [
            'facebook' => "Growth Tip: " . $topic,
            'instagram' => "Before & After: " . $topic,
            'twitter' => "Quick tip: " . $topic,
            'linkedin' => "Industry insight: " . $topic,
        ];

        return $titles[$platform] ?? $topic;
    }

    protected function generateHashtags(string $topic, Collection $keywords): array
    {
        $baseHashtags = ['#BusinessGrowth', '#DigitalMarketing', '#Entrepreneur'];
        $topicHashtags = array_map(fn($k) => '#' . str_replace(' ', '', $k), $keywords->pluck('keyword')->take(5)->toArray());
        
        return array_unique(array_merge($baseHashtags, $topicHashtags));
    }

    protected function generateProductDescription(string $topic): string
    {
        return <<<HTML
<h2>Revolutionize Your {$topic} Strategy</h2>
<p>Our innovative solution transforms how you approach {$topic}. Built for modern businesses seeking sustainable growth.</p>

<h3>Key Features:</h3>
<ul>
<li>AI-powered optimization tools</li>
<li>Seamless integration with your workflow</li>
<li>Data-driven insights and analytics</li>
<li>24/7 customer support</li>
</ul>

<h3>Why Choose Us:</h3>
<p>With proven results across industries, our platform delivers measurable ROI and helps you achieve your growth objectives faster.</p>

<h3>Get Started Today:</h3>
<p>Join thousands of satisfied customers who have transformed their business with our solution. Start your free trial now!</p>
HTML;
    }

    public function scheduleContent(Collection $calendar, Tenant $tenant): Collection
    {
        $scheduled = collect();
        
        foreach ($calendar as $item) {
            $content = new Content();
            $content->tenant_id = $tenant->id;
            $content->type = $item['type'];
            $content->title = $item['title'];
            $content->content = $item['content'];
            $content->excerpt = $item['excerpt'] ?? '';
            $content->scheduled_at = $item['scheduled_at'];
            $content->tags = $item['keywords'] ?? [];
            $content->status = 'scheduled';
            
            if ($content->save()) {
                $scheduled->push($content);
            }
        }

        return $scheduled;
    }

    public function getNextBestPostingTime(Tenant $tenant): string
    {
        $analyticsService = new \App\Services\AnalyticsService();
        $bestTimes = $analyticsService->getBestPostingTime($tenant->id);
        
        if (!empty($bestTimes)) {
            $bestHour = array_key_first($bestTimes);
            return now()->setHour($bestHour)->setMinute(0)->toDateTimeString();
        }

        return now()->addDay()->setTime(10, 0)->toDateTimeString();
    }
}