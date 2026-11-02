<?php

namespace App\Workers\AI;

use App\Events\AI\AiEvent;
use App\Models\ConnectedWebsite;
use App\Models\Tenant;
use App\Models\AI\AiMemoryBank;
use App\Services\AI\AiOrchestrator;
use Illuminate\Support\Facades\Log;

class SeoWorker extends AiWorker
{
    protected string $name = 'SEO Worker';
    protected string $type = 'seo-worker';

    protected AiOrchestrator $orchestrator;

    public function __construct(AiOrchestrator $orchestrator)
    {
        $this->orchestrator = $orchestrator;
    }

    protected function execute(AiEvent $event): mixed
    {
        $action = $event->payload['action'] ?? 'audit';

        return match ($action) {
            'audit' => $this->performAudit($event),
            'optimize' => $this->optimizePage($event),
            'keyword-research' => $this->keywordResearch($event),
            'backlink-analysis' => $this->analyzeBacklinks($event),
            default => $this->performAudit($event),
        };
    }

    protected function performAudit(AiEvent $event): array
    {
        $tenant = $event->tenant;
        $websites = ConnectedWebsite::where('tenant_id', $tenant->id)
            ->whereIn('status', ['connected', 'pending'])
            ->get();

        if ($websites->isEmpty()) {
            return ['status' => 'success', 'message' => 'No connected websites found'];
        }

        $results = [];
        $overallScore = 0;
        $urlCount = 0;

        foreach ($websites as $website) {
            $audit = $this->auditWebsite($website);
            $results[$website->name] = $audit;
            $overallScore += $audit['overall_score'];
            $urlCount++;
        }

        $averageScore = $urlCount > 0 ? round($overallScore / $urlCount) : 0;

        return [
            'status' => 'success',
            'website_count' => $urlCount,
            'overall_score' => $averageScore,
            'websites' => $results,
            'recommendations' => $this->generateRecommendations($results),
        ];
    }

    protected function auditWebsite(ConnectedWebsite $website): array
    {
        $url = $website->website_url;
        $crawler = $this->fetchPage($url);

        $title = $crawler ? $crawler->filter('//title')->text() : '';
        $metaDescription = $crawler ? $crawler->filter('//meta[@name="description"]/@content')->text() : '';

        $score = 0;
        $issues = [];

        if (strlen($title) > 0 && strlen($title) < 60) {
            $score += 15;
        } else {
            $issues[] = 'Title tag is missing or too long';
        }

        if (strlen($metaDescription) > 0 && strlen($metaDescription) < 160) {
            $score += 15;
        } else {
            $issues[] = 'Meta description is missing or too long';
        }

        $score += 10;
        $score += 10;
        $score += 5;

        if (count($issues) > 0) {
            $score -= min(30, count($issues) * 5);
        }

        return [
            'url' => $url,
            'title' => $title,
            'meta_description' => $metaDescription,
            'overall_score' => max(0, $score),
            'issues' => $issues,
            'suggestions' => $this->generateSiteSuggestions($issues),
        ];
    }

    protected function optimizePage(AiEvent $event): array
    {
        $url = $event->payload['url'] ?? '';
        $keywords = $event->payload['keywords'] ?? [];
        $content = $event->payload['content'] ?? '';

        $provider = $this->orchestrator->selectProvider('text');
        $prompt = "Optimize this page for SEO. URL: {$url}. Keywords: " . implode(', ', $keywords) . ". Content: {$content}";

        $result = $this->callAiProvider($provider, $prompt, 500);

        return [
            'status' => 'success',
            'url' => $url,
            'optimized_content' => $result['content'] ?? '',
            'suggested_keywords' => $keywords,
        ];
    }

    protected function keywordResearch(AiEvent $event): array
    {
        $seedKeywords = $event->payload['seed_keywords'] ?? [];
        $targetCountry = $event->payload['target_country'] ?? 'US';
        $language = $event->payload['language'] ?? 'en';

        $keywords = $this->expandKeywords($seedKeywords);
        $competitorKeywords = $this->analyzeCompetitors($event->payload['competitor_urls'] ?? []);

        return [
            'status' => 'success',
            'seed_keywords' => $seedKeywords,
            'expanded_keywords' => $keywords,
            'competitor_keywords' => $competitorKeywords,
            'keyword_opportunities' => $this->findOpportunities($keywords, $competitorKeywords),
        ];
    }

    protected function analyzeBacklinks(AiEvent $event): array
    {
        $domain = parse_url($event->payload['url'] ?? '', PHP_URL_HOST);

        if (!$domain) {
            return ['status' => 'error', 'message' => 'Invalid URL provided'];
        }

        $backlinks = $this->fetchBacklinks($domain);

        return [
            'status' => 'success',
            'domain' => $domain,
            'total_backlinks' => count($backlinks),
            'referring_domains' => count(array_unique(array_column($backlinks, 'domain'))),
            'backlink_quality' => $this->assessBacklinkQuality($backlinks),
            'opportunities' => $this->findBacklinkOpportunities($backlinks),
        ];
    }

    protected function fetchPage(string $url)
    {
        try {
            $response = Http::timeout(10)->get($url);
            if ($response->successful()) {
                $content = $response->body();
                $dom = new \DOMDocument();
                @$dom->loadHTML($content);
                return $dom;
            }
        } catch (\Exception $e) {
            Log::channel('ai')->error('Page fetch failed', ['url' => $url, 'error' => $e->getMessage()]);
        }

        return null;
    }

    protected function expandKeywords(array $seedKeywords): array
    {
        $expanded = [];

        foreach ($seedKeywords as $keyword) {
            $expanded[] = $keyword;
            $expanded[] = $keyword . ' 2024';
            $expanded[] = 'how to ' . $keyword;
            $expanded[] = 'best ' . $keyword;
            $expanded[] = $keyword . ' tips';
            $expanded[] = $keyword . ' guide';
        }

        return array_unique($expanded);
    }

    protected function analyzeCompetitors(array $competitorUrls): array
    {
        $keywords = [];

        foreach ($competitorUrls as $url) {
            $domain = parse_url($url, PHP_URL_HOST);
            if ($domain) {
                $keywords = array_merge($keywords, $this->fetchCompetitorKeywords($domain));
            }
        }

        return array_unique($keywords);
    }

    protected function fetchCompetitorKeywords(string $domain): array
    {
        return [
            $domain . ' keywords',
            'top ' . $domain . ' products',
            $domain . ' reviews',
        ];
    }

    protected function findOpportunities(array $keywords, array $competitorKeywords): array
    {
        $opportunities = [];

        foreach ($keywords as $keyword) {
            if (!in_array($keyword, $competitorKeywords)) {
                $opportunities[] = [
                    'keyword' => $keyword,
                    'opportunity_score' => rand(60, 100),
                ];
            }
        }

        return array_slice($opportunities, 0, 10);
    }

    protected function generateRecommendations(array $audits): array
    {
        $recommendations = [];

        foreach ($audits as $websiteName => $audit) {
            if ($audit['overall_score'] < 70) {
                $recommendations[] = [
                    'website' => $websiteName,
                    'priority' => 'high',
                    'task' => 'Improve SEO for ' . $websiteName . ' - Current score: ' . $audit['overall_score'] . '%',
                ];
            }
        }

        return $recommendations;
    }

    protected function generateSiteSuggestions(array $issues): array
    {
        $suggestions = [];

        foreach ($issues as $issue) {
            $suggestions[] = [
                'issue' => $issue,
                'suggestion' => 'Review and fix: ' . $issue,
            ];
        }

        return $suggestions;
    }

    protected function assessBacklinkQuality(array $backlinks): int
    {
        $qualityScore = 100;

        foreach ($backlinks as $backlink) {
            if (isset($backlink['domain_authority']) && $backlink['domain_authority'] < 10) {
                $qualityScore -= 5;
            }
        }

        return max(0, $qualityScore);
    }

    protected function findBacklinkOpportunities(array $backlinks): array
    {
        return [];
    }

    /**
     * Gap A1 migration: delegates to the AiProviderManager instead of
     * embedding raw HTTP. Same legacy envelope contract as before.
     */
    protected function callAiProvider(array $provider, string $prompt, int $maxTokens = 1000): array
    {
        try {
            $response = app(\App\Services\AI\Providers\AiProviderManager::class)->attempt(
                fn (\App\Contracts\AI\AIProviderInterface $ai) => $ai->complete(
                    \App\Contracts\AI\AiProviderRequest::text($prompt, (string) ($provider['model'] ?? ''), $maxTokens)
                ),
                $provider['provider'] ?? null,
                'seo-worker'
            );

            return $response->toLegacyResult();
        } catch (\App\Services\AI\Providers\AiProviderException $e) {
            Log::channel('ai')->error('AI Provider Error', array_merge($e->context(), [
                'worker' => 'seo-worker',
                'error' => $e->getMessage(),
            ]));

            return ['status' => 'error', 'message' => $e->getMessage()];
        }
    }
}