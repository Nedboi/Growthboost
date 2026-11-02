<?php

namespace App\AI\Workers;

use App\Models\Product;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;

class SalesAssistantWorker extends AbstractWorker
{
    protected string $queue = 'ai-high';
    protected int $timeout = 180;
    protected int $maxRetries = 3;

    public function getSupportedEvents(): array
    {
        return [
            'conversation.started',
            'message.received',
            'product.in_view',
            'product.click',
            'checkout.initiated',
            'support.requested',
            'schedule.daily',
            'schedule.hourly',
        ];
    }

    protected function execute(array $payload): mixed
    {
        $conversationId = $payload['conversation_id'] ?? uniqid('conv_');
        $userId = $payload['user_id'] ?? null;
        $message = $payload['message'] ?? '';
        $channel = $payload['channel'] ?? 'web';
        $tenantId = $payload['tenant_id'] ?? null;

        $response = $this->processConversation($conversationId, $userId, $message, $channel, $tenantId);

        $this->storeConversation($conversationId, $userId, $message, $response, $channel);

        return [
            'status' => 'completed',
            'conversation_id' => $conversationId,
            'response' => $response['message'] ?? null,
        ];
    }

    public function processConversation(string $conversationId, ?int $userId, string $message, string $channel, ?int $tenantId): array
    {
        $context = $this->getContext($conversationId, $userId, $tenantId);
        $intent = $this->detectIntent($message, $context);
        $response = $this->generateResponse($intent, $message, $context);

        return $response;
    }

    protected function detectIntent(string $message, array $context): array
    {
        $message = strtolower($message);

        $patterns = [
            'question' => ['what is', 'how does', 'what are', 'describe', 'explain', 'difference'],
            'comparison' => ['vs', 'compare', 'versus', 'better than', 'alternative'],
            'recommendation' => ['recommend', 'suggest', 'recommendation', 'good for'],
            'bundle' => ['bundle', 'package', 'deal', 'set', 'combo'],
            'checkout' => ['buy', 'purchase', 'order', 'checkout', 'cart', 'add to cart'],
            'support' => ['help', 'support', 'issue', 'problem', 'trouble', 'refund'],
            'greeting' => ['hi', 'hello', 'hey', 'good morning', 'good afternoon'],
        ];

        foreach ($patterns as $type => $keywords) {
            foreach ($keywords as $keyword) {
                if (str_contains($message, $keyword)) {
                    return ['type' => $type, 'confidence' => 0.85];
                }
            }
        }

        return ['type' => 'general_question', 'confidence' => 0.6];
    }

    protected function generateResponse(array $intent, string $message, array $context): array
    {
        return match ($intent['type']) {
            'question' => $this->handleQuestion($message, $context),
            'comparison' => $this->handleComparison($message, $context),
            'recommendation' => $this->handleRecommendation($message, $context),
            'bundle' => $this->handleBundle($message, $context),
            'checkout' => $this->handleCheckout($message, $context),
            'support' => $this->handleSupport($message, $context),
            'greeting' => $this->handleGreeting(),
            default => $this->handleGeneralQuestion($message, $context),
        };
    }

    protected function handleQuestion(string $message, array $context): array
    {
        $product = $this->findProductByQuery($message);

        if ($product) {
            return [
                'message' => "Hi there! I'm happy to help you with {$product->name}. " .
                    "This product features: {$product->description}. " .
                    "It's currently " . ($product->sale_price ? "on sale for \${$product->sale_price}" : "priced at \${$product->price}") .
                    ". Would you like to see more details or suggestions?",
                'suggestions' => ['See reviews', 'See related products', 'Add to cart'],
                'product' => $product,
            ];
        }

        return [
            'message' => "I'd be happy to help! Could you tell me which product you're interested in? " .
                "Or I can browse our catalog for you based on your needs.",
            'suggestions' => ['Show me products', 'Best sellers', 'New arrivals'],
        ];
    }

    protected function handleComparison(string $message, array $context): array
    {
        $products = $this->extractProductNames($message);
        $foundProducts = Product::whereIn('name', $products)
            ->orWhere('sku', $products)
            ->get();

        if (count($foundProducts) < 2) {
            return [
                'message' => "To give you the best comparison, could you specify which two products you'd like to compare? " .
                    "Or would you like me to show you similar products?",
                'suggestions' => ['Show similar products', 'Show by category'],
            ];
        }

        $comparison = $this->buildComparisonResponse($foundProducts);

        return [
            'message' => $comparison['title'],
            'comparison' => $comparison['data'],
            'suggestions' => ['Buy the one I like', 'See more details', 'Find alternatives'],
        ];
    }

    protected function buildComparisonResponse(Collection $products): array
    {
        $rows = [];
        foreach ($products as $product) {
            $rows[] = [
                'name' => $product->name,
                'price' => '$' . $product->price,
                'rating' => $product->reviews_avg_rating ?? 4.5,
                'reviews' => $product->reviews_count ?? 0,
                'in_stock' => $product->in_stock ?? true,
                'image' => $product->image_url,
            ];
        }

        return [
            'title' => "Product Comparison",
            'data' => $rows,
        ];
    }

    protected function handleRecommendation(string $message, array $context): array
    {
        $category = $this->extractCategory($message);
        $budget = $this->extractBudget($message);

        $query = Product::query();

        if ($category) {
            $query->where('category', 'like', '%' . $category . '%');
        }

        if ($budget) {
            $query->where('price', '<=', $budget);
        }

        $products = $query->inStock()
            ->orderByDesc('views')
            ->limit(5)
            ->get();

        if ($products->isEmpty()) {
            return [
                'message' => "I couldn't find any products matching your criteria. " .
                    "Would you like to see our top picks or browse all products?",
                'suggestions' => ['Top picks', 'New arrivals', 'Best sellers'],
            ];
        }

        $productList = $this->formatProductList($products);

        return [
            'message' => "Based on your interest, I'd recommend these products:",
            'products' => $productList,
            'suggestions' => ['See reviews', 'Add to cart', 'Similar products'],
        ];
    }

    protected function handleBundle(string $message, array $context): array
    {
        $primaryProduct = $this->findPrimaryProduct($message);

        if (!$primaryProduct) {
            return [
                'message' => "To suggest a bundle, which product are you interested in?",
                'suggestions' => ['Browse products', 'Top sellers', 'Accessories'],
            ];
        }

        $bundle = $this->createBundleRecommendation($primaryProduct);

        return [
            'message' => "Perfect! I found a great bundle for {$primaryProduct->name}:",
            'bundle' => $bundle,
            'total_original' => $bundle['original_total'],
            'total_bundle' => $bundle['bundle_price'],
            'savings' => $bundle['savings'],
            'suggestions' => ['Add bundle to cart', 'Create custom bundle', 'View individual products'],
        ];
    }

    protected function createBundleRecommendation(Product $product): array
    {
        $complements = $this->findComplementaryProducts($product);
        $originalTotal = $product->price + $complements->sum('price');
        $bundlePrice = $originalTotal * 0.85;
        $savings = $originalTotal - $bundlePrice;

        return [
            'product' => $product,
            'accessories' => $complements->take(2),
            'original_total' => number_format($originalTotal, 2),
            'bundle_price' => number_format($bundlePrice, 2),
            'savings' => number_format($savings, 2),
        ];
    }

    protected function handleCheckout(string $message, array $context): array
    {
        $cartItems = $context['cart_items'] ?? [];

        if (empty($cartItems)) {
            return [
                'message' => "Your cart is empty. Would you like to add some products first?",
                'suggestions' => ['Browse products', 'View recommendations', 'Special offers'],
            ];
        }

        $total = array_sum(array_column($cartItems, 'price'));
        $productList = $this->formatProductList(collect($cartItems));

        return [
            'message' => "Great! You have " . count($cartItems) . " item(s) in your cart totaling \${$total}. Ready to checkout?",
            'cart' => $productList,
            'total' => number_format($total, 2),
            'checkout_url' => $context['tenant_url'] . '/checkout',
            'suggestions' => ['Continue shopping', 'Apply coupon', 'Proceed to checkout'],
        ];
    }

    protected function handleSupport(string $message, array $context): array
    {
        return [
            'message' => "I'm here to help! What issue can I assist you with today?",
            'channel' => 'support',
            'support_options' => [
                ['type' => 'refund', 'label' => 'Refund request'],
                ['type' => 'order', 'label' => 'Order status'],
                ['type' => 'product', 'label' => 'Product issue'],
                ['type' => 'technical', 'label' => 'Technical support'],
            ],
            'escalate' => "If you'd prefer to speak with a human agent, let me know.",
        ];
    }

    protected function handleGreeting(): array
    {
        return [
            'message' => "Hello! 👋 I'm your personal sales assistant. I can help you find products, answer questions, compare items, or even save you money with bundles. What can I help you with today?",
            'suggestions' => ['Find a product', 'Make a recommendation', 'See special offers', 'Need help?'],
        ];
    }

    protected function handleGeneralQuestion(string $message, array $context): array
    {
        $relatedProducts = $this->searchProducts($message);

        if ($relatedProducts->isNotEmpty()) {
            return [
                'message' => "I found some relevant products for you:",
                'products' => $this->formatProductList($relatedProducts->take(3)),
                'suggestions' => ['Learn more', 'Compare', 'Buy'],
            ];
        }

        return [
            'message' => "I'm still learning! Could you rephrase your question or tell me what you're looking for?",
            'suggestions' => ['Browse products', 'Get recommendation', 'Ask about a specific item'],
        ];
    }

    protected function getContext(string $conversationId, ?int $userId, ?int $tenantId): array
    {
        $cacheKey = "conversation_context_{$conversationId}";
        $context = Cache::get($cacheKey, []);

        $context['tenant_id'] = $tenantId;
        $context['user_id'] = $userId;
        $context['tenant_url'] = config('app.url');
        $context['cart_items'] = [];
        $context['viewed_products'] = [];
        $context['search_history'] = [];

        return $context;
    }

    protected function storeConversation(string $conversationId, $userId, string $message, array $response, string $channel): void
    {
        $logEntry = [
            'conversation_id' => $conversationId,
            'user_id' => $userId,
            'message' => $message,
            'response' => $response,
            'channel' => $channel,
            'timestamp' => now(),
        ];

        Log::channel('ai')->info('Sales Assistant Conversation', $logEntry);

        $this->appendToConversationHistory($conversationId, $logEntry);
    }

    protected function appendToConversationHistory(string $conversationId, array $logEntry): void
    {
        $key = "conv_history_{$conversationId}";
        $history = Cache::get($key, []);
        $history[] = $logEntry;
        Cache::put($key, $history, now()->addDays(30));
    }

    protected function findProductByQuery(string $query): ?Product
    {
        return Product::where('name', 'like', '%' . $query . '%')
            ->orWhere('sku', $query)
            ->orWhere('description', 'like', '%' . $query . '%')
            ->inRandomOrder()
            ->first();
    }

    protected function extractProductNames(string $message): array
    {
        preg_match_all('/"([^"]+)"|\'([^\']+)\'/', $message, $matches);
        $names = array_merge($matches[1], $matches[2]);
        return array_map('ucfirst', $names);
    }

    protected function extractCategory(string $message): ?string
    {
        $categories = ['electronics', 'fashion', 'beauty', 'home', 'sports', 'books', 'toys'];

        foreach ($categories as $category) {
            if (stripos($message, $category) !== false) {
                return $category;
            }
        }

        return null;
    }

    protected function extractBudget(string $message): ?float
    {
        if (preg_match('/\$(\d+(?:\.\d+)?)/', $message, $matches)) {
            return (float) $matches[1];
        }

        return null;
    }

    protected function findPrimaryProduct(string $message): ?Product
    {
        $patterns = ['"([^"]+)"', "'([^']+)'", 'for ([^,]+)'];

        foreach ($patterns as $pattern) {
            if (preg_match('/' . $pattern . '/i', $message, $matches)) {
                return $this->findProductByQuery($matches[1]);
            }
        }

        return null;
    }

    protected function findComplementaryProducts(Product $product): Collection
    {
        return Product::where('tenant_id', $product->tenant_id)
            ->whereIn('category', [$product->category])
            ->where('id', '!=', $product->id)
            ->inStock()
            ->inRandomOrder()
            ->limit(3)
            ->get();
    }

    protected function searchProducts(string $query): Collection
    {
        return Product::where('tenant_id', 1)
            ->where(function ($q) use ($query) {
                $q->where('name', 'like', '%' . $query . '%')
                    ->orWhere('description', 'like', '%' . $query . '%')
                    ->orWhere('tags', 'like', '%' . $query . '%')
                    ->orWhere('category', 'like', '%' . $query . '%');
            })
            ->inStock()
            ->limit(5)
            ->get();
    }

    protected function formatProductList(Collection $products): array
    {
        return $products->map(function ($p) {
            return [
                'id' => $p->id,
                'name' => $p->name,
                'price' => $p->price,
                'sale_price' => $p->sale_price,
                'image' => $p->image_url,
                'url' => $p->getRouteToSite(),
                'in_stock' => $p->in_stock ?? true,
                'is_on_sale' => $p->isOnSale(),
                'rating' => $p->reviews_avg_rating ?? 4.5,
            ];
        })->toArray();
    }

    protected function getUserId(array $payload): ?int
    {
        return $payload['user_id'] ?? $payload['customer_id'] ?? null;
    }

    public function getConversationHistory(string $conversationId): array
    {
        $key = "conv_history_{$conversationId}";
        return Cache::get($key, []);
    }

    public function getRecommendationsForUser(int $userId, ?int $tenantId = null): array
    {
        $context = [
            'user_id' => $userId,
            'tenant_id' => $tenantId,
            'cart_items' => [],
            'viewed_products' => [],
            'search_history' => [],
            'tenant_url' => config('app.url'),
        ];

        $intent = ['type' => 'recommendation', 'confidence' => 0.9];

        return $this->handleRecommendation('recommend me products', $context);
    }

    public function generateCheckoutLink(Collection $cartItems, string $tenantUrl): string
    {
        $itemIds = $cartItems->pluck('id')->implode(',');
        return $tenantUrl . '/checkout?items=' . $itemIds;
    }
}