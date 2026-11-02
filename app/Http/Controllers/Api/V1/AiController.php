<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Services\AiEngineService;
use App\Services\PlatformAdaptationService;
use App\Services\SEOServices\SeoOptimizationService;
use App\Services\SEOServices\ContentCalendarService;
use App\Services\SEOServices\CompetitorIntelligenceService;
use App\Services\SEOServices\ContentPerformanceAnalyzer;
use App\Services\SEOServices\GrowthRecommendationService;
use Illuminate\Http\Request;

class AiController extends Controller
{
    public function __construct(
        protected AiEngineService $aiService,
        protected PlatformAdaptationService $adaptationService,
        protected SeoOptimizationService $seoService,
        protected ContentCalendarService $calendarService,
        protected CompetitorIntelligenceService $competitorService,
        protected ContentPerformanceAnalyzer $performanceAnalyzer,
        protected GrowthRecommendationService $growthService
    ) {}

    public function seoTitle(Request $request)
    {
        $validated = $request->validate([
            'content' => 'required|string',
            'platform' => 'nullable|string|default:general',
        ]);

        $result = $this->aiService->generateSeoTitle($validated['content'], $validated['platform'] ?? 'general');

        return response()->json($result);
    }

    public function metaDescription(Request $request)
    {
        $validated = $request->validate([
            'content' => 'required|string',
            'platform' => 'nullable|string|default:general',
        ]);

        $result = $this->aiService->generateMetaDescription($validated['content'], $validated['platform'] ?? 'general');

        return response()->json($result);
    }

    public function productDescription(Request $request)
    {
        $validated = $request->validate([
            'title' => 'required|string',
            'features' => 'nullable|string',
        ]);

        $result = $this->aiService->generateProductDescription(
            $validated['title'],
            $validated['features'] ?? ''
        );

        return response()->json($result);
    }

    public function blogContent(Request $request)
    {
        $validated = $request->validate([
            'topic' => 'required|string',
            'keywords' => 'nullable|string',
        ]);

        $result = $this->aiService->generateBlogContent(
            $validated['topic'],
            $validated['keywords'] ?? ''
        );

        return response()->json($result);
    }

    public function hashtags(Request $request)
    {
        $validated = $request->validate([
            'content' => 'required|string',
            'count' => 'nullable|integer|default:10',
        ]);

        $result = $this->aiService->generateHashtags(
            $validated['content'],
            $validated['count'] ?? 10
        );

        return response()->json($result);
    }

    public function keywords(Request $request)
    {
        $validated = $request->validate([
            'content' => 'required|string',
        ]);

        $result = $this->aiService->generateKeywords($validated['content']);

        return response()->json($result);
    }

    public function socialCaptions(Request $request)
    {
        $validated = $request->validate([
            'content' => 'required|string',
            'platform' => 'required|string|in:facebook,instagram,linkedin,x,tiktok',
        ]);

        $result = $this->aiService->generateSocialCaptions(
            $validated['content'],
            $validated['platform']
        );

        return response()->json($result);
    }

    public function callToAction(Request $request)
    {
        $validated = $request->validate([
            'content' => 'required|string',
            'action' => 'nullable|string|default:buy',
        ]);

        $result = $this->aiService->generateCallToAction(
            $validated['content'],
            $validated['action'] ?? 'buy'
        );

        return response()->json($result);
    }

    public function postingTime(Request $request)
    {
        $validated = $request->validate([
            'content' => 'required|string',
            'audience' => 'nullable|string|default:general',
        ]);

        $result = $this->aiService->generatePostingTime(
            $validated['content'],
            $validated['audience'] ?? 'general'
        );

        return response()->json($result);
    }

    public function translate(Request $request)
    {
        $validated = $request->validate([
            'content' => 'required|string',
            'language' => 'required|string',
        ]);

        $result = $this->aiService->translateContent(
            $validated['content'],
            $validated['language']
        );

        return response()->json($result);
    }

    public function usage(Request $request)
    {
        $tenant = app('tenant');

        $usage = \App\Models\AiUsage::forTenant($tenant->id)
            ->selectRaw('feature_type, sum(tokens_used) as total_tokens, count(*) as requests')
            ->groupBy('feature_type')
            ->get();

        $totalTokens = \App\Models\AiUsage::getTotalTokensThisMonth($tenant->id);
        $limit = $tenant->currentPlan?->ai_tokens_limit ?? 10000;

        return response()->json([
            'total_tokens_this_month' => $totalTokens,
            'token_limit' => $limit,
            'remaining_tokens' => max(0, $limit - $totalTokens),
            'by_feature' => $usage,
        ]);
    }

    public function extractKeywords(Request $request)
    {
        $validated = $request->validate([
            'content' => 'required|string',
            'count' => 'nullable|integer|min:1|max:30|default:10',
        ]);

        $keywords = $this->seoService->extractKeywords($validated['content'], $validated['count'] ?? 10);

        return response()->json([
            'status' => 'success',
            'keywords' => $keywords,
        ]);
    }

    public function optimizeContent(Request $request)
    {
        $validated = $request->validate([
            'content' => 'required|string',
            'title' => 'nullable|string',
            'keywords' => 'nullable|array',
        ]);

        $content = new \App\Models\Content();
        $content->content = $validated['content'];
        $content->title = $validated['title'] ?? 'Content';
        $content->tags = $validated['keywords'] ?? [];

        $optimization = $this->seoService->optimizeContentForSeo($content, $validated['keywords'] ?? []);

        return response()->json([
            'status' => 'success',
            'optimization' => $optimization,
        ]);
    }

    public function generateSeoTitle(Request $request)
    {
        $validated = $request->validate([
            'title' => 'required|string',
            'keywords' => 'nullable|array',
        ]);

        $title = $this->seoService->generateSeoTitle($validated['title'], $validated['keywords'] ?? []);

        return response()->json([
            'status' => 'success',
            'seo_title' => $title,
        ]);
    }

    public function generateMetaDescription(Request $request)
    {
        $validated = $request->validate([
            'content' => 'required|string',
            'keywords' => 'nullable|array',
        ]);

        $description = $this->seoService->generateMetaDescription($validated['content'], $validated['keywords'] ?? []);

        return response()->json([
            'status' => 'success',
            'meta_description' => $description,
        ]);
    }

    public function generateKeywordCluster(Request $request)
    {
        $validated = $request->validate([
            'keyword' => 'required|string',
            'count' => 'nullable|integer|min:5|max:50|default:20',
        ]);

        $cluster = $this->seoService->generateKeywordCluster($validated['keyword'], $validated['count'] ?? 20);

        return response()->json([
            'status' => 'success',
            'seed_keyword' => $validated['keyword'],
            'keywords' => $cluster->toArray(),
        ]);
    }

    public function generateFAQs(Request $request)
    {
        $validated = $request->validate([
            'content' => 'required|string',
            'count' => 'nullable|integer|min:3|max:10|default:5',
        ]);

        $faqs = $this->seoService->generateFAQs($validated['content'], $validated['count'] ?? 5);

        return response()->json([
            'status' => 'success',
            'faqs' => $faqs->toArray(),
        ]);
    }

    public function generateContentCalendar(Request $request)
    {
        $tenant = app('tenant');
        
        $validated = $request->validate([
            'months' => 'nullable|integer|min:1|max:6|default:3',
            'topics' => 'nullable|array',
        ]);

        $calendar = $this->calendarService->generateOptimizedCalendar(
            $tenant,
            $validated['months'] ?? 3,
            $validated['topics'] ?? []
        );

        return response()->json([
            'status' => 'success',
            'calendar' => $calendar->toArray(),
        ]);
    }

    public function scheduleContent(Request $request)
    {
        $tenant = app('tenant');
        
        $validated = $request->validate([
            'calendar' => 'required|array',
        ]);

        $scheduled = $this->calendarService->scheduleContent(collect($validated['calendar']), $tenant);

        return response()->json([
            'status' => 'success',
            'scheduled_count' => $scheduled->count(),
            'content' => $scheduled->toArray(),
        ]);
    }

    public function analyzeCompetitors(Request $request)
    {
        $tenant = app('tenant');
        
        $validated = $request->validate([
            'limit' => 'nullable|integer|min:1|max:10|default:5',
        ]);

        $analysis = $this->competitorService->analyzeCompetitors($tenant, $validated['limit'] ?? 5);

        return response()->json([
            'status' => 'success',
            'competitors' => $analysis->toArray(),
        ]);
    }

    public function getCompetitiveReport(Request $request)
    {
        $tenant = app('tenant');
        
        $report = $this->competitorService->generateCompetitiveReport($tenant);

        return response()->json([
            'status' => 'success',
            'report' => $report,
        ]);
    }

    public function identifyContentGaps(Request $request)
    {
        $tenant = app('tenant');
        
        $gaps = $this->performanceAnalyzer->generateContentGapAnalysis($tenant);

        return response()->json([
            'status' => 'success',
            'gaps' => $gaps->toArray(),
        ]);
    }

    public function analyzeContentPerformance(Request $request)
    {
        $tenant = app('tenant');
        
        $days = $request->get('days', 30);
        
        $analysis = $this->performanceAnalyzer->analyzeContentPerformance($tenant, $days);

        return response()->json([
            'status' => 'success',
            'analysis' => $analysis,
        ]);
    }

    public function generateGrowthReport(Request $request)
    {
        $tenant = app('tenant');
        
        $report = $this->growthService->generateGrowthReport($tenant);

        return response()->json([
            'status' => 'success',
            'report' => $report,
        ]);
    }

    public function getGrowthScore(Request $request)
    {
        $tenant = app('tenant');
        
        $score = $this->growthService->generateGrowthScore($tenant);

        return response()->json([
            'status' => 'success',
            'score' => $score,
        ]);
    }

    public function getDailyTasks(Request $request)
    {
        $tenant = app('tenant');
        
        $tasks = $this->growthService->getDailyGrowthTasks($tenant);

        return response()->json([
            'status' => 'success',
            'tasks' => $tasks->toArray(),
        ]);
    }

    public function getWeeklyGoals(Request $request)
    {
        $tenant = app('tenant');
        
        $goals = $this->growthService->getWeeklyGrowthGoals($tenant);

        return response()->json([
            'status' => 'success',
            'goals' => $goals,
        ]);
    }

    public function getMonthlyTargets(Request $request)
    {
        $tenant = app('tenant');
        
        $targets = $this->growthService->getMonthlyGrowthTargets($tenant);

        return response()->json([
            'status' => 'success',
            'targets' => $targets,
        ]);
    }

    public function performSeoAudit(Request $request)
    {
        $tenant = app('tenant');
        
        $audit = $this->seoService->performSeoAudit($tenant);

        return response()->json([
            'status' => 'success',
            'audit' => $audit,
        ]);
    }
}
