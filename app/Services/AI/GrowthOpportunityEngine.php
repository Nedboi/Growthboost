<?php

namespace App\Services\AI;

use App\Enums\PostStatus;
use App\Models\Tenant;
use App\Models\Product;
use App\Models\User;
use App\Models\AI\AiOpportunity;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Collection;

class GrowthOpportunityEngine
{
    protected array $opportunityTypes = [
        'product' => self::class,
        'customer' => self::class,
        'content' => self::class,
        'seo' => self::class,
        'cross_sell' => self::class,
        'upsell' => self::class,
        'retention' => self::class,
        'inventory' => self::class,
        'campaign' => self::class,
        'social' => self::class,
    ];

    public function findOpportunities(Tenant $tenant): Collection
    {
        $opportunities = collect([]);

        $opportunities = $opportunities->merge($this->findProductOpportunities($tenant));
        $opportunities = $opportunities->merge($this->findCustomerOpportunities($tenant));
        $opportunities = $opportunities->merge($this->findInventoryOpportunities($tenant));
        $opportunities = $opportunities->merge($this->findContentOpportunities($tenant));
        $opportunities = $opportunities->merge($this->findCampaignOpportunities($tenant));

        return $opportunities->unique('type')->values();
    }

    protected function findProductOpportunities(Tenant $tenant): Collection
    {
        $opportunities = collect([]);

        $products = Product::where('tenant_id', $tenant->id)->get();

        foreach ($products as $product) {
            $trendingScore = $this->calculateTrendingScore($product);
            if ($trendingScore > 80) {
                $opportunities->push($this->createOpportunity(
                    $tenant,
                    'product_opportunity',
                    "Trending: {$product->name}",
                    "Product is trending with {$product->views} views",
                    3,
                    0.85,
                    ['product_id' => $product->id, 'suggested_action' => 'Create promotional campaign']
                ));
            }

            if ($product->conversion_rate < 0.02 && $product->views > 50) {
                $opportunities->push($this->createOpportunity(
                    $tenant,
                    'seo_opportunity',
                    "Improve SEO for {$product->name}",
                    "Product has low conversion despite high views",
                    2,
                    0.75,
                    ['product_id' => $product->id, 'suggested_action' => 'Optimize SEO title and description']
                ));
            }
        }

        return $opportunities;
    }

    protected function findCustomerOpportunities(Tenant $tenant): Collection
    {
        $opportunities = collect([]);

        $atRiskCustomers = $this->findAtRiskCustomers($tenant);
        foreach ($atRiskCustomers as $customer) {
            if ($customer['churn_probability'] > 0.6) {
                $opportunities->push($this->createOpportunity(
                    $tenant,
                    'retention_opportunity',
                    'Retarget At-Risk Customers',
                    "Customer has {$customer['days_since_last_order']} days since last order",
                    4,
                    $customer['churn_probability'],
                    ['customer_id' => $customer['id'], 'intervention' => 'winback_campaign']
                ));
            }
        }

        $upsellOpportunities = $this->findUpsellOpportunities($tenant);
        foreach ($upsellOpportunities as $opp) {
            $opportunities->push($this->createOpportunity(
                $tenant,
                'upsell_opportunity',
                $opp['title'],
                $opp['description'],
                2,
                $opp['confidence'],
                $opp['metadata']
            ));
        }

        $crossSellOpportunities = $this->findCrossSellOpportunities($tenant);
        foreach ($crossSellOpportunities as $opp) {
            $opportunities->push($this->createOpportunity(
                $tenant,
                'cross_sell_opportunity',
                $opp['title'],
                $opp['description'],
                2,
                $opp['confidence'],
                $opp['metadata']
            ));
        }

        return $opportunities;
    }

    protected function findInventoryOpportunities(Tenant $tenant): Collection
    {
        $opportunities = collect([]);

        $lowStockProducts = Product::where('tenant_id', $tenant->id)
            ->where('stock', '<=', 5)
            ->where('stock', '>', 0)
            ->get();

        foreach ($lowStockProducts as $product) {
            $opportunities->push($this->createOpportunity(
                $tenant,
                'inventory_opportunity',
                "Restock: {$product->name}",
                "Only {$product->stock} units left in stock",
                3,
                0.9,
                ['product_id' => $product->id, 'suggested_action' => 'Create urgency campaign or restock']
            ));
        }

        return $opportunities;
    }

    protected function findContentOpportunities(Tenant $tenant): Collection
    {
        $opportunities = collect([]);

        $posts = $tenant->socialPosts()->where('status', strval(PostStatus::SUCCESS->value))->latest()->limit(10)->get();

        foreach ($posts as $post) {
            $engagementScore = ($post->likes ?? 0) + ($post->comments ?? 0) + ($post->shares ?? 0);
            if ($engagementScore > 50) {
                $opportunities->push($this->createOpportunity(
                    $tenant,
                    'content_opportunity',
                    'Replicate Successful Content',
                    "This post type performed well with {$engagementScore} engagements",
                    2,
                    0.8,
                    ['post_id' => $post->id, 'style' => 'similar_successful_pattern']
                ));
            }
        }

        return $opportunities;
    }

    protected function findCampaignOpportunities(Tenant $tenant): Collection
    {
        $opportunities = collect([]);

        $recentlyPurchasedProducts = Product::where('tenant_id', $tenant->id)
            ->where('total_sold', '>', 10)
            ->orderByDesc('total_sold')
            ->limit(5)
            ->get();

        foreach ($recentlyPurchasedProducts as $product) {
            if ($product->total_sold > 50) {
                $opportunities->push($this->createOpportunity(
                    $tenant,
                    'campaign_opportunity',
                    "Promote Top Seller: {$product->name}",
                    "Product has sold {$product->total_sold} units - consider bulk promotion",
                    3,
                    0.85,
                    ['product_id' => $product->id, 'suggested_action' => 'Create bulk discount campaign']
                ));
            }
        }

        return $opportunities;
    }

    protected function findAtRiskCustomers(Tenant $tenant): array
    {
        $customers = User::where('tenant_id', $tenant->id)
            ->where('status', 'active')
            ->get();

        return $customers->map(function ($customer) {
            $lastOrder = $customer->orders()
                ->where('status', 'completed')
                ->orderBy('created_at', 'desc')
                ->first();

            $daysSinceLastOrder = $lastOrder 
                ? $lastOrder->created_at->diffInDays(now()) 
                : 90;

            $churnProbability = min(0.95, $daysSinceLastOrder / 180);

            return [
                'id' => $customer->id,
                'churn_probability' => $churnProbability,
                'days_since_last_order' => $daysSinceLastOrder,
            ];
        })->filter(fn($c) => $c['churn_probability'] > 0.3)->toArray();
    }

    protected function findUpsellOpportunities(Tenant $tenant): Collection
    {
        $opportunities = collect([]);

        $products = Product::where('tenant_id', $tenant->id)
            ->where('price', '>', 0)
            ->get();

        foreach ($products as $product) {
            if ($product->views > 100 && $product->conversion_rate < 0.05) {
                $opportunities->push([
                    'title' => "Upsell: {$product->name}",
                    'description' => "High interest, low conversion - consider bundle or upgrade",
                    'confidence' => 0.75,
                    'metadata' => ['product_id' => $product->id],
                ]);
            }
        }

        return $opportunities;
    }

    protected function findCrossSellOpportunities(Tenant $tenant): Collection
    {
        $opportunities = collect([]);

        $products = Product::where('tenant_id', $tenant->id)->get();

        $categories = $products->pluck('category')->unique()->filter()->toArray();

        foreach ($categories as $category) {
            $categoryProducts = $products->where('category', $category);
            if ($categoryProducts->count() > 5) {
                $topProducts = $categoryProducts->orderByDesc('total_sold')->limit(3)->pluck('id')->toArray();
                $opportunities->push([
                    'title' => "Cross-sell within {$category}",
                    'description' => "Customers who bought one item may want others",
                    'confidence' => 0.7,
                    'metadata' => ['product_ids' => $topProducts, 'category' => $category],
                ]);
            }
        }

        return $opportunities;
    }

    protected function calculateTrendingScore(Product $product): int
    {
        $viewScore = min(100, ($product->views / 1000) * 40);
        $salesScore = min(100, ($product->total_sold / 100) * 30);
        $recencyScore = min(100, (30 - $product->created_at->diffInDays(now())) / 30 * 30);

        return (int) ($viewScore + $salesScore + $recencyScore);
    }

    protected function createOpportunity(
        Tenant $tenant,
        string $type,
        string $title,
        string $description,
        int $priority = 2,
        float $confidence = 0.5,
        array $metadata = []
    ): array {
        return AiOpportunity::create([
            'tenant_id' => $tenant->id,
            'type' => $type,
            'priority' => $priority,
            'confidence' => $confidence,
            'title' => $title,
            'description' => $description,
            'reason' => "AI detected opportunity through analysis",
            'recommended_action' => $metadata['suggested_action'] ?? null,
            'estimated_impact' => $metadata['estimated_impact'] ?? 0,
            'status' => AiOpportunity::STATUS_PENDING,
            'expires_at' => now()->addDays(7),
            'metadata' => $metadata,
        ]);
    }

    public function getOpportunities(Tenant $tenant, string $status = 'pending', int $limit = 50): Collection
    {
        return AiOpportunity::where('tenant_id', $tenant->id)
            ->where('status', $status)
            ->orderBy('priority', 'desc')
            ->orderBy('confidence', 'desc')
            ->limit($limit)
            ->get();
    }

    public function dismissOpportunity(int $opportunityId, int $tenantId): bool
    {
        $opportunity = AiOpportunity::where('tenant_id', $tenantId)
            ->where('id', $opportunityId)
            ->first();

        if (!$opportunity) {
            return false;
        }

        $opportunity->dismiss();
        return true;
    }
}