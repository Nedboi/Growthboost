<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Services\AnalyticsService;
use Illuminate\Http\Request;

class AnalyticsController extends Controller
{
    public function __construct(protected AnalyticsService $analyticsService) {}

    public function dashboard(Request $request)
    {
        $tenant = app('tenant');
        $days = $request->get('days', 30);

        return response()->json($this->analyticsService->getDashboardStats($tenant->id));
    }

    public function posts(Request $request)
    {
        $tenant = app('tenant');
        $days = $request->get('days', 30);

        return response()->json([
            'posts_published' => $this->analyticsService->getPostsPublished($tenant->id, $days),
            'total_clicks' => $this->analyticsService->getClicks($tenant->id, $days),
        ]);
    }

    public function engagement(Request $request)
    {
        $tenant = app('tenant');
        $days = $request->get('days', 30);

        return response()->json($this->analyticsService->getEngagement($tenant->id, $days));
    }

    public function followers(Request $request)
    {
        $tenant = app('tenant');
        $days = $request->get('days', 30);

        return response()->json($this->analyticsService->getFollowersGrowth($tenant->id, $days));
    }

    public function topContent(Request $request)
    {
        $tenant = app('tenant');
        $limit = $request->get('limit', 10);

        return response()->json($this->analyticsService->getTopPerformingContent($tenant->id, $limit));
    }

    public function bestPostingTime(Request $request)
    {
        $tenant = app('tenant');

        return response()->json($this->analyticsService->getBestPostingTime($tenant->id));
    }
}
