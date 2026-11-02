<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\AiRecommendation;
use App\Models\AiOptimizationHistory;
use App\Models\SeoScore;
use App\Models\SocialScore;
use App\Models\VisibilityScore;
use App\Models\ContentQualityScore;
use App\Models\MerchantPreferences;
use App\Models\CampaignPerformance;
use App\Models\OptimizationReport;
use App\Services\AI\AIOrchestrationService;
use Illuminate\Http\Request;

class AIOptimizationController extends Controller
{
    protected AIOrchestrationService $optimizer;

    public function __construct(AIOrchestrationService $optimizer)
    {
        $this->middleware('auth:sanctum');
        $this->optimizer = $optimizer;
    }

    public function optimizeContent(Request $request): \Illuminate\Http\JsonResponse
    {
        $request->validate([
            'type' => 'required|string|in:content,seo,social,visibility',
            'content' => 'required_without:product_id|string',
            'product_id' => 'nullable|exists:products,id',
            'platform' => 'nullable|string',
        ]);

        $data = $request->only(['content', 'platform', 'product_id']);
        
        $result = $this->optimizer->optimizeContent($request->type, $data);

        return response()->json($result);
    }

    public function getRecommendations(Request $request): \Illuminate\Http\JsonResponse
    {
        $recommendations = AiRecommendation::where('tenant_id', $request->user()->tenant_id)
            ->where('status', 'pending')
            ->orderBy('created_at', 'desc')
            ->limit($request->input('limit', 20))
            ->get();

        return response()->json([
            'recommendations' => $recommendations,
            'total' => AiRecommendation::where('tenant_id', $request->user()->tenant_id)
                ->where('status', 'pending')
                ->count(),
        ]);
    }

    public function getScores(Request $request): \Illuminate\Http\JsonResponse
    {
        $tenantId = $request->user()->tenant_id;
        
        $scores = [
            'seo' => SeoScore::where('tenant_id', $tenantId)
                ->latest()
                ->first(),
            'social' => SocialScore::where('tenant_id', $tenantId)
                ->latest()
                ->first(),
            'visibility' => VisibilityScore::where('tenant_id', $tenantId)
                ->latest()
                ->first(),
            'content' => ContentQualityScore::where('tenant_id', $tenantId)
                ->latest()
                ->first(),
        ];

        return response()->json($scores);
    }

    public function getPreferences(Request $request): \Illuminate\Http\JsonResponse
    {
        $preferences = MerchantPreferences::firstOrCreate(
            ['tenant_id' => $request->user()->tenant_id],
            [
                'branding_style' => 'professional',
                'tone_of_voice' => 'friendly',
                'preferred_platforms' => ['instagram', 'facebook'],
            ]
        );

        return response()->json($preferences);
    }

    public function updatePreferences(Request $request): \Illuminate\Http\JsonResponse
    {
        $preferences = MerchantPreferences::updateOrCreate(
            ['tenant_id' => $request->user()->tenant_id],
            $request->only([
                'branding_style',
                'tone_of_voice',
                'preferred_platforms',
                'emoji_preference',
                'hashtag_preference',
                'cta_preference',
                'auto_publish_enabled',
            ])
        );

        return response()->json(['preferences' => $preferences]);
    }

    public function getCampaignPerformance(Request $request): \Illuminate\Http\JsonResponse
    {
        $campaigns = CampaignPerformance::where('tenant_id', $request->user()->tenant_id)
            ->with('campaign')
            ->orderBy('measured_at', 'desc')
            ->limit(30)
            ->get();

        return response()->json([
            'campaigns' => $campaigns,
            'summary' => [
                'total_impressions' => $campaigns->sum('impressions'),
                'total_clicks' => $campaigns->sum('clicks'),
                'total_conversions' => $campaigns->sum('conversions'),
                'overall_ctr' => $campaigns->avg('ctr'),
                'overall_roi' => $campaigns->avg('roi'),
            ],
        ]);
    }

    public function generateReport(Request $request): \Illuminate\Http\JsonResponse
    {
        $request->validate([
            'entity_type' => 'required|string',
            'entity_id' => 'required|integer',
        ]);

        $report = OptimizationReport::create([
            'tenant_id' => $request->user()->tenant_id,
            'entity_type' => $request->entity_type,
            'entity_id' => $request->entity_id,
            'seo_score_before' => 0,
            'seo_score_after' => 0,
            'smo_score_before' => 0,
            'smo_score_after' => 0,
            'scored_at' => now(),
        ]);

        return response()->json(['report' => $report]);
    }
}