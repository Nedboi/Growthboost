<?php

namespace App\Http\Controllers\Api\V1;

use App\AI\Workers\RecommendationWorker;
use App\Http\Controllers\Controller;
use Illuminate\Http\Request;

class RecommendationController extends Controller
{
    public function frequentlyBoughtTogether(Request $request, int $productId)
    {
        $tenantId = $request->user()->tenant_id ?? $request->tenant_id;
        $worker = new RecommendationWorker();

        $recommendations = $worker->getFrequentlyBoughtTogether($productId, $tenantId);

        return response()->json([
            'recommendations' => $recommendations,
            'count' => count($recommendations),
        ]);
    }

    public function customersAlsoBought(Request $request, int $productId)
    {
        $tenantId = $request->user()->tenant_id ?? $request->tenant_id;
        $worker = new RecommendationWorker();

        $recommendations = $worker->getCustomersAlsoBought($productId, $tenantId);

        return response()->json([
            'recommendations' => $recommendations,
            'count' => count($recommendations),
        ]);
    }

    public function recommendedForUser(Request $request)
    {
        $userId = $request->user()->id;
        $tenantId = $request->user()->tenant_id;
        $worker = new RecommendationWorker();

        $recommendations = $worker->getRecommendedForYou($userId, $tenantId);

        return response()->json([
            'recommendations' => $recommendations,
            'count' => count($recommendations),
        ]);
    }

    public function recentlyViewed(Request $request)
    {
        $userId = $request->user()->id;
        $tenantId = $request->user()->tenant_id;
        $worker = new RecommendationWorker();

        $recommendations = $worker->getRecentlyViewed($userId, $tenantId);

        return response()->json([
            'recommendations' => $recommendations,
            'count' => count($recommendations),
        ]);
    }

    public function trendingNearYou(Request $request)
    {
        $tenantId = $request->user()->tenant_id;
        $location = $request->location;
        $season = $request->season;
        $worker = new RecommendationWorker();

        $recommendations = $worker->getTrendingNearBy($location, $season, $tenantId);

        return response()->json([
            'recommendations' => $recommendations,
            'count' => count($recommendations),
        ]);
    }

    public function newArrivals(Request $request)
    {
        $tenantId = $request->user()->tenant_id;
        $worker = new RecommendationWorker();

        $recommendations = $worker->getNewArrivals($tenantId);

        return response()->json([
            'recommendations' => $recommendations,
            'count' => count($recommendations),
        ]);
    }

    public function priceDrops(Request $request)
    {
        $productId = $request->product_id;
        $tenantId = $request->user()->tenant_id;
        $worker = new RecommendationWorker();

        $recommendations = $worker->checkPriceDropAlerts($productId, $tenantId);

        return response()->json([
            'recommendations' => $recommendations,
        ]);
    }

    public function backInStock(Request $request)
    {
        $productId = $request->product_id;
        $tenantId = $request->user()->tenant_id;
        $worker = new RecommendationWorker();

        $recommendations = $worker->checkBackInStockAlerts($productId, $tenantId);

        return response()->json([
            'recommendations' => $recommendations,
        ]);
    }
}