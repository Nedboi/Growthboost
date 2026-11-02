<?php

namespace App\Services\SEOServices;

use App\Enums\PostStatus;
use App\Models\Content;
use App\Models\Tenant;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Http;

class SeoOptimizationService
{
    protected ?string $apiKey;

    public function __construct()
    {
        $this->apiKey = config('services.openai.key');
    }

    public function extractKeywords(string $content, int $count = 10): array
    {
        if (! $this->apiKey) {
            return $this->getFallbackKeywords($content, $count);
        }

        try {
            $response = Http::withHeaders([
                'Authorization' => 'Bearer ' . $this->apiKey,
            ])->post('https://api.openai.com/v1/chat/completions', [
                'model' => 'gpt-3.5-turbo',
                'messages' => [
                    ['role' => 'user', 'content' => "Extract the top {$count} SEO keywords from this content. Return as a JSON array of keywords, each with 'keyword', 'search_volume' (estimate 0-100), and 'difficulty' (0-100):\n\n{$content}"],
                ],
                'max_tokens' => 500,
                'temperature' => 0.3,
            ]);

            if ($response->successful()) {
                $data = $response->json();
                $keywords = json_decode($data['choices'][0]['message']['content'] ?? '[]', true);
                
                if (is_array($keywords)) {
                    return $keywords;
                }
            }
        } catch (\Exception $e) {
            // Continue to fallback
        }

        return $this->getFallbackKeywords($content, $count);
    }

    protected function getFallbackKeywords(string $content, int $count): array
    {
        $words = str_word_count(strtolower(strip_tags($content)), 1);
        $wordFrequency = array_count_values($words);
        arsort($wordFrequency);
        
        $keywords = [];
        $i = 0;
        foreach ($wordFrequency as $word => $frequency) {
            if ($i >= $count) break;
            if (strlen($word) > 3 && $frequency > 1) {
                $keywords[] = [
                    'keyword' => $word,
                    'search_volume' => min(100, $frequency * 10),
                    'difficulty' => min(100, 50 + $frequency * 2),
                ];
                $i++;
            }
        }

        return $keywords;
    }

    public function optimizeContentForSeo(Content $content, array $targetKeywords = []): array
    {
        $optimization = [
            'seo_title' => $this->generateSeoTitle($content->title, $targetKeywords),
            'meta_description' => $this->generateMetaDescription($content->content, $targetKeywords),
            'focus_keyword' => $this->determineFocusKeyword($content->content, $targetKeywords),
            'keyword_density' => $this->calculateKeywordDensity($content->content, $targetKeywords),
            'suggested_modifications' => $this->suggestContentModifications($content, $targetKeywords),
        ];

        return $optimization;
    }

    public function generateSeoTitle(string $title, array $keywords = []): string
    {
        if (! $this->apiKey) {
            return substr($title, 0, 60) . ' - Grow your business';
        }

        try {
            $keywordString = implode(', ', $keywords);
            $prompt = "Generate an SEO-optimized title (max 60 characters) for: '{$title}' with keywords: {$keywordString}. Include the primary keyword naturally.";

            $response = Http::withHeaders([
                'Authorization' => 'Bearer ' . $this->apiKey,
            ])->post('https://api.openai.com/v1/chat/completions', [
                'model' => 'gpt-3.5-turbo',
                'messages' => [['role' => 'user', 'content' => $prompt]],
                'max_tokens' => 100,
                'temperature' => 0.7,
            ]);

            if ($response->successful()) {
                return trim($response->json()['choices'][0]['message']['content'] ?? $title);
            }
        } catch (\Exception $e) {
            // Continue to fallback
        }

        return substr($title, 0, 55) . ' | ' . ($keywords[0]['keyword'] ?? 'Business');
    }

    public function generateMetaDescription(string $content, array $keywords = []): string
    {
        if (! $this->apiKey) {
            return substr(strip_tags($content), 0, 155) . '...';
        }

        try {
            $keywordString = implode(', ', array_column($keywords, 'keyword'));
            $prompt = "Generate a compelling meta description (max 155 characters) for this content. Include primary keywords naturally: {$keywordString}\n\nContent: " . substr($content, 0, 500);

            $response = Http::withHeaders([
                'Authorization' => 'Bearer ' . $this->apiKey,
            ])->post('https://api.openai.com/v1/chat/completions', [
                'model' => 'gpt-3.5-turbo',
                'messages' => [['role' => 'user', 'content' => $prompt]],
                'max_tokens' => 100,
                'temperature' => 0.7,
            ]);

            if ($response->successful()) {
                return trim($response->json()['choices'][0]['message']['content'] ?? '');
            }
        } catch (\Exception $e) {
            // Continue to fallback
        }

        return substr(strip_tags($content), 0, 150) . '... Learn more.';
    }

    protected function determineFocusKeyword(string $content, array $keywords): array
    {
        if (empty($keywords)) {
            $extracted = $this->extractKeywords($content);
            return $extracted[0] ?? ['keyword' => 'business', 'search_volume' => 50, 'difficulty' => 50];
        }

        usort($keywords, function($a, $b) {
            return ($b['search_volume'] ?? 0) <=> ($a['search_volume'] ?? 0);
        });

        return $keywords[0] ?? ['keyword' => 'business', 'search_volume' => 50, 'difficulty' => 50];
    }

    protected function calculateKeywordDensity(string $content, array $keywords): array
    {
        $wordCount = str_word_count(strip_tags($content));
        $densities = [];

        foreach ($keywords as $kw) {
            $keyword = strtolower($kw['keyword']);
            $matches = preg_match_all('/\b' . preg_quote($keyword, '/') . '\b/i', $content);
            $density = $wordCount > 0 ? round(($matches / $wordCount) * 100, 2) : 0;
            $densities[] = [
                'keyword' => $keyword,
                'density' => $density,
                'ideal_range' => [1, 3],
                'status' => $density >= 1 && $density <= 3 ? 'optimal' : ($density > 3 ? 'high' : 'low'),
            ];
        }

        return $densities;
    }

    protected function suggestContentModifications(Content $content, array $keywords): array
    {
        $suggestions = [];
        $contentLength = str_word_count(strip_tags($content->content));

        if ($contentLength < 500) {
            $suggestions[] = 'Consider expanding content to at least 500 words for better SEO';
        }

        if ($contentLength > 3000) {
            $suggestions[] = 'Content is quite long - consider breaking into sections with subheadings';
        }

        $hashtags = $this->extractHashtags($content->content);
        if (empty($hashtags)) {
            $suggestions[] = 'Add relevant hashtags for social media sharing';
        }

        if (!preg_match('/<h[2-6]/', $content->content)) {
            $suggestions[] = 'Add subheadings (H2-H3) to improve content structure';
        }

        if (!preg_match('/\b(links?|resources|references)\b/i', $content->content)) {
            $suggestions[] = 'Consider adding internal or external links for authority';
        }

        return $suggestions;
    }

    protected function extractHashtags(string $content): array
    {
        preg_match_all('/#[\w-]+/', $content, $matches);
        return $matches[0] ?? [];
    }

    public function generateContentCalendar(int $weeks = 4, array $topics = []): Collection
    {
        $calendar = collect();
        $dates = $this->getOptimalPostingDates($weeks);

        foreach ($dates as $index => $date) {
            $topic = $topics[$index % count($topics)] ?? "Content Topic " . ($index + 1);
            
            $calendar->push([
                'date' => $date,
                'topic' => $topic,
                'type' => $this->determineContentType($topic),
                'keywords' => $this->extractKeywords($topic, 5),
                'format' => $this->suggestContentFormat($topic),
                'platforms' => $this->suggestPlatforms($topic),
            ]);
        }

        return $calendar;
    }

    protected function getOptimalPostingDates(int $weeks): array
    {
        $dates = [];
        $startDate = now()->startOfDay();

        for ($i = 0; $i < $weeks * 5; $i++) {
            $date = $startDate->copy()->addDays($i);
            $dayOfWeek = $date->dayOfWeek;
            
            if (in_array($dayOfWeek, [1, 2, 3, 4, 5])) {
                $dates[] = $date->copy()->setTime(10, 0)->format('Y-m-d H:i:s');
            }
        }

        return $dates;
    }

    protected function determineContentType(string $topic): string
    {
        $topicLower = strtolower($topic);
        
        if (strpos($topicLower, 'how to') !== false || strpos($topicLower, 'guide') !== false) {
            return 'tutorial';
        }
        
        if (strpos($topicLower, 'trend') !== false || strpos($topicLower, 'news') !== false) {
            return 'news';
        }
        
        if (strpos($topicLower, 'case study') !== false || strpos($topicLower, 'example') !== false) {
            return 'case_study';
        }
        
        return 'blog';
    }

    protected function suggestContentFormat(string $topic): string
    {
        $formats = ['listicle', 'how-to', 'comparison', 'review', 'interview'];
        return $formats[array_rand($formats)];
    }

    protected function suggestPlatforms(string $topic): array
    {
        $platforms = ['linkedin', 'twitter', 'facebook', 'instagram'];
        
        $topicLower = strtolower($topic);
        if (strpos($topicLower, 'business') !== false || strpos($topicLower, 'professional') !== false) {
            return ['linkedin', 'twitter'];
        }
        
        if (strpos($topicLower, 'visual') !== false || strpos($topicLower, 'image') !== false) {
            return ['instagram', 'facebook'];
        }

        return $platforms;
    }

    public function performSeoAudit(Tenant $tenant): array
    {
        $audit = [
            'tenant_id' => $tenant->id,
            'audit_date' => now()->toDateTimeString(),
            'overall_score' => 0,
            'issues' => [],
            'recommendations' => [],
            'strengths' => [],
        ];

        $score = 0;
        $maxScore = 5;

        $connectedWebsites = $tenant->connectedWebsites()->where('status', 'connected')->get();
        
        if ($connectedWebsites->count() > 0) {
            $score += 1;
            $audit['strengths'][] = 'Connected websites detected';
        } else {
            $audit['issues'][] = 'No connected websites found';
            $audit['recommendations'][] = 'Connect at least one website for SEO tracking';
        }

        $socialAccounts = $tenant->socialAccounts()->where('is_connected', 1)->get();
        
        if ($socialAccounts->count() >= 3) {
            $score += 1;
            $audit['strengths'][] = 'Multiple social accounts connected';
        } else {
            $audit['issues'][] = 'Fewer than 3 social accounts connected';
            $audit['recommendations'][] = 'Connect more social accounts for cross-platform visibility';
        }

        $contents = $tenant->contents()->where('status', 'published')->count();
        
        if ($contents > 10) {
            $score += 1;
            $audit['strengths'][] = 'Good content volume for SEO';
        } elseif ($contents > 0) {
            $audit['issues'][] = 'Limited published content';
            $audit['recommendations'][] = 'Publish more content to improve SEO ranking';
        } else {
            $audit['issues'][] = 'No published content';
            $audit['recommendations'][] = 'Start creating and publishing content';
        }

        $posts = $tenant->socialPosts()->where('status', strval(PostStatus::SUCCESS->value))->count();
        
        if ($posts > 20) {
            $score += 1;
            $audit['strengths'][] = 'Active social media presence';
        } elseif ($posts > 0) {
            $audit['issues'][] = 'Low social media activity';
            $audit['recommendations'][] = 'Increase posting frequency to boost engagement';
        } else {
            $audit['issues'][] = 'No successful social posts';
            $audit['recommendations'][] = 'Create and publish social content';
        }

        $audit['overall_score'] = round(($score / $maxScore) * 100);

        if ($audit['overall_score'] < 50) {
            $audit['recommendations'][] = 'Critical: Focus on connecting websites and creating content';
        }

        return $audit;
    }

    public function generateKeywordCluster(string $seedKeyword, int $count = 20): Collection
    {
        if (! $this->apiKey) {
            return $this->getFallbackKeywordCluster($seedKeyword, $count);
        }

        try {
            $response = Http::withHeaders([
                'Authorization' => 'Bearer ' . $this->apiKey,
            ])->post('https://api.openai.com/v1/chat/completions', [
                'model' => 'gpt-3.5-turbo',
                'messages' => [[
                    'role' => 'user',
                    'content' => "Generate a keyword cluster for SEO around '{$seedKeyword}'. Return as JSON array with 'keyword', 'type' (primary, secondary, long_tail, question), 'search_volume' (0-100), 'difficulty' (0-100), and 'intent' (informational, transactional, navigational). Generate {$count} keywords."
                ]],
                'max_tokens' => 1000,
                'temperature' => 0.7,
            ]);

            if ($response->successful()) {
                $data = $response->json();
                $keywords = json_decode($data['choices'][0]['message']['content'] ?? '[]', true);
                
                if (is_array($keywords)) {
                    return collect($keywords);
                }
            }
        } catch (\Exception $e) {
            // Continue to fallback
        }

        return $this->getFallbackKeywordCluster($seedKeyword, $count);
    }

    protected function getFallbackKeywordCluster(string $seedKeyword, int $count): Collection
    {
        $clusters = [
            'how to ' . $seedKeyword,
            $seedKeyword . ' guide',
            $seedKeyword . ' tips',
            'best ' . $seedKeyword,
            $seedKeyword . ' 2024',
            'what is ' . $seedKeyword,
            $seedKeyword . ' examples',
            'beginner ' . $seedKeyword,
            $seedKeyword . ' tutorial',
            $seedKeyword . ' review',
        ];

        $keywords = collect();
        for ($i = 0; $i < $count; $i++) {
            $keyword = $clusters[$i % count($clusters)] . ($i > 0 ? " " . $seedKeyword : "");
            $keywords->push([
                'keyword' => $keyword,
                'type' => $i === 0 ? 'primary' : ($i < $count / 3 ? 'secondary' : 'long_tail'),
                'search_volume' => rand(30, 100),
                'difficulty' => rand(20, 80),
                'intent' => $i === 0 ? 'informational' : ($i < 2 ? 'transactional' : 'informational'),
            ]);
        }

        return $keywords;
    }

    public function generateFAQs(string $content, int $count = 5): Collection
    {
        if (! $this->apiKey) {
            return $this->getFallbackFAQs($content, $count);
        }

        try {
            $response = Http::withHeaders([
                'Authorization' => 'Bearer ' . $this->apiKey,
            ])->post('https://api.openai.com/v1/chat/completions', [
                'model' => 'gpt-3.5-turbo',
                'messages' => [[
                    'role' => 'user',
                    'content' => "Generate {$count} relevant FAQ questions and answers based on this content. Return as JSON array with 'question' and 'answer' fields:\n\n" . substr($content, 0, 1000)
                ]],
                'max_tokens' => 500,
                'temperature' => 0.7,
            ]);

            if ($response->successful()) {
                $data = $response->json();
                $faqs = json_decode($data['choices'][0]['message']['content'] ?? '[]', true);
                
                if (is_array($faqs)) {
                    return collect($faqs);
                }
            }
        } catch (\Exception $e) {
            // Continue to fallback
        }

        return $this->getFallbackFAQs($content, $count);
    }

    protected function getFallbackFAQs(string $content, int $count): Collection
    {
        $faqs = collect();
        $words = str_word_count(strtolower(strip_tags($content)), 1);
        $keywords = array_unique(array_slice(array_count_values($words), 0, 10));

        foreach (array_slice($keywords, 0, $count) as $keyword) {
            if (strlen($keyword) > 3) {
                $faqs->push([
                    'question' => 'What is ' . $keyword . '?',
                    'answer' => 'Based on the content, ' . $keyword . ' is an important concept related to business growth and digital marketing strategies.',
                ]);
            }
        }

        return $faqs;
    }
}