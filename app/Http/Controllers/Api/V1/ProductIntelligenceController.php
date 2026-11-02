<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Product;
use App\Models\ProductIntelligence;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class ProductIntelligenceController extends Controller
{
    public function healthScore(Request $request, int $product)
    {
        $tenantId = Auth::user()->tenant_id ?? app('tenant')->id;
        
        $product = Product::forTenant($tenantId)->findOrFail($product);
        
        if (!$product->intelligence) {
            return response()->json([
                'status' => 'success',
                'health_score' => 0,
                'is_analyzed' => false,
            ]);
        }

        $intelligence = $product->intelligence;
        $healthScore = $this->calculateHealthScore($intelligence);

        return response()->json([
            'status' => 'success',
            'product_id' => $product->id,
            'health_score' => $healthScore,
            'is_analyzed' => true,
            'factors' => $this->identifyHealthFactors($intelligence),
        ]);
    }

    public function recommendations(Request $request, int $product)
    {
        $tenantId = Auth::user()->tenant_id ?? app('tenant')->id;
        
        $product = Product::forTenant($tenantId)->findOrFail($product);
        
        if (!$product->intelligence) {
            return response()->json([
                'status' => 'success',
                'recommendations' => [],
            ]);
        }

        $recommendations = $this->buildFullRecommendations($product->intelligence, $product);

        return response()->json([
            'status' => 'success',
            'product_id' => $product->id,
            'recommendations' => $recommendations,
        ]);
    }

    public function analyze(Request $request, int $product)
    {
        $tenantId = Auth::user()->tenant_id ?? app('tenant')->id;
        
        $product = Product::forTenant($tenantId)->findOrFail($product);

        $worker = new \App\AI\Workers\ProductIntelligenceWorker();
        $result = $worker->execute([
            'product' => $product->toArray(),
            'tenant_id' => $tenantId,
            'event_type' => 'product.intelligence_analyzed',
        ]);

        return response()->json([
            'status' => 'success',
            'data' => $result,
        ]);
    }

    protected function calculateHealthScore(array $intelligence): int
    {
        $score = 50;
        
        $score += ($intelligence['seo_score'] ?? 50) * 0.3;
        $score += ($intelligence['trending_score'] ?? 50) * 0.2;
        $score += ($intelligence['virality_score'] ?? 50) * 0.2;
        $score += (100 - abs($intelligence['inventory_turnover_rate'] ?? 0)) * 0.15;
        $score += abs($intelligence['demand_forecasting']['competition_level'] ?? 50) * 0.15;

        return (int) min(100, max(0, $score));
    }

    protected function identifyHealthFactors(array $intelligence): array
    {
        $factors = [];
        
        if (($intelligence['seo_score'] ?? 0) < 60) {
            $factors[] = 'low_seo_score';
        }
        
        if (($intelligence['trending_score'] ?? 0) < 50) {
            $factors[] = 'declining_trending';
        }
        
        if (($intelligence['inventory_turnover_rate'] ?? 0) > 50) {
            $factors[] = 'high_inventory';
        }
        
        if (($intelligence['demand_forecasting']['competition_level'] ?? 0) > 7) {
            $factors[] = 'high_competition';
        }

        return $factors;
    }

    protected function buildFullRecommendations(array $intelligence, Product $product): array
    {
        $recommendations = [];

        if (($intelligence['trending_score'] ?? 0) > 60) {
            $recommendations[] = [
                'type' => 'posting',
                'title' => 'High Trending Potential',
                'priority' => 'high',
                'action' => 'Publish social content within 24 hours',
                'confidence' => $intelligence['trending_score'],
            ];
        }

        if (!empty($intelligence['cross_sell_opportunities']['recommended_products'] ?? [])) {
            $recommendations[] = [
                'type' => 'cross_sell',
                'title' => 'Cross-sell Opportunities',
                'priority' => 'high',
                'action' => 'Bundle with complementary products',
                'confidence' => 85,
            ];
        }

        if (!empty($intelligence['upsell_opportunities'] ?? [])) {
            $recommendations[] = [
                'type' => 'upsell',
                'title' => 'Premium Options Available',
                'priority' => 'medium',
                'action' => 'Create premium variant',
                'confidence' => 75,
            ];
        }

        if (!empty($intelligence['bundle_opportunities']['potential_bundles'] ?? [])) {
            $recommendations[] = [
                'type' => 'bundle',
                'title' => 'Bundle Creation Opportunity',
                'priority' => 'high',
                'action' => 'Create product bundle',
                'confidence' => $intelligence['bundle_opportunities']['expected_revenue_uplift'] ?? 15,
            ];
        }

        $saleRec = $this->generateSaleRecommendation($intelligence, $product);
        if ($saleRec) {
            $recommendations[] = $saleRec;
        }

        $postingRec = $this->generatePostingRecommendation($intelligence);
        if ($postingRec) {
            $recommendations[] = $postingRec;
        }

        return $recommendations;
    }

    protected function generateSaleRecommendation(array $intelligence, Product $product): ?array
    {
        $demand = $intelligence['demand_forecasting'] ?? [];
        $predicted = $demand['predicted_next_month'] ?? 0;
        
        if ($predicted < 100) {
            return [
                'type' => 'price',
                'title' => 'Price Optimization Opportunity',
                'priority' => 'medium',
                'action' => 'Consider a promotional discount',
                'discount_range' => '10-15%',
                'confidence' => 70,
            ];
        }

        return null;
    }

    protected function generatePostingRecommendation(array $intelligence): ?array
    {
        $bestTime = $intelligence['best_posting_time']['recommended_time'] ?? null;
        $virality = $intelligence['virality_score'] ?? 50;
        
        if ($virality > 50 && $bestTime) {
            return [
                'type' => 'content',
                'title' => 'Optimal Posting Time',
                'priority' => 'high',
                'action' => "Post between {$bestTime}",
                'time' => $bestTime,
                'confidence' => $virality,
            ];
        }

        return null;
    }
}