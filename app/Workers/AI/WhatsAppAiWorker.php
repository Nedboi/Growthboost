<?php

namespace App\Workers\AI;

use App\Events\AI\AiEvent;
use App\Models\AI\AiMemoryBank;
use App\Models\ConnectedWebsite;
use App\Models\Tenant;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class WhatsAppAiWorker extends AiWorker
{
    protected string $name = 'WhatsApp AI Worker';

    protected string $type = 'whatsapp-worker';

    protected ConnectedWebsite $website;

    protected AiMemoryBank $memoryBank;

    public function __construct(?ConnectedWebsite $website = null)
    {
        $this->website = $website;
        $this->memoryBank = new AiMemoryBank;
    }

    protected function execute(AiEvent $event): mixed
    {
        $action = $event->payload['action'] ?? 'send';

        return match ($action) {
            'send' => $this->sendMessage($event),
            'generate' => $this->generateMessage($event),
            'converse' => $this->converse($event),
            'search' => $this->searchProducts($event),
            'recommend' => $this->recommendProducts($event),
            'broadcast' => $this->broadcastMessage($event),
            'auto-respond' => $this->autoRespond($event),
            default => $this->sendMessage($event),
        };
    }

    protected function sendMessage(AiEvent $event): array
    {
        $tenant = $event->tenant;
        $customerPhone = $event->payload['phone'] ?? null;
        $message = $event->payload['message'] ?? '';

        if (! $customerPhone) {
            return ['status' => 'error', 'message' => 'Customer phone number required'];
        }

        $website = $this->getTenantWebsite($tenant);
        if (! $website || ! $website->hasWhatsAppEnabled()) {
            return ['status' => 'error', 'message' => 'WhatsApp not configured for this tenant'];
        }

        $result = $this->sendWhatsAppMessage($website, $customerPhone, $message);

        return [
            'status' => 'success',
            'phone' => $customerPhone,
            'message' => $message,
            'sent' => $result['success'] ?? false,
        ];
    }

    protected function generateMessage(AiEvent $event): array
    {
        $tenant = $event->tenant;
        $trigger = $event->payload['trigger'] ?? '';
        $context = $event->payload['context'] ?? [];

        $customerPhone = $context['phone'] ?? null;
        $productId = $context['product_id'] ?? null;

        if ($customerPhone) {
            $customer = $this->getCustomerByPhone($tenant, $customerPhone);
            if ($customer) {
                $message = $this->generatePersonalizedMessage($trigger, $customer);

                return [
                    'status' => 'success',
                    'message' => $message,
                    'phone' => $customerPhone,
                ];
            }
        }

        if ($productId) {
            $product = $this->getProductByTenant($tenant, $productId);
            if ($product) {
                $message = $this->generateProductMessage($trigger, $product);

                return [
                    'status' => 'success',
                    'message' => $message,
                    'product_id' => $productId,
                ];
            }
        }

        return ['status' => 'error', 'message' => 'Unable to generate message'];
    }

    protected function converse(AiEvent $event): array
    {
        $tenant = $event->tenant;
        $customerPhone = $event->payload['phone'] ?? null;
        $query = $event->payload['query'] ?? '';

        if (! $customerPhone) {
            return ['status' => 'error', 'message' => 'Customer phone required'];
        }

        $intent = $this->detectIntent($query);

        return match ($intent) {
            'product_search' => $this->searchProducts($event),
            'recommendation' => $this->recommendProducts($event),
            'order_tracking' => $this->trackOrder($event),
            'support' => $this->provideSupport($event),
            default => $this->generateConversationResponse($event, $intent),
        };
    }

    protected function broadcastMessage(AiEvent $event): array
    {
        $tenant = $event->tenant;
        $message = $event->payload['message'] ?? '';
        $audience = $event->payload['audience'] ?? 'all';

        $customers = $this->getCustomersByAudience($tenant, $audience);

        $results = [];
        foreach ($customers as $customer) {
            $phone = $customer['phone'] ?? null;
            if ($phone) {
                $personalized = $this->personalizeMessage($message, $customer);
                $result = $this->sendMessageToPhone($phone, $personalized);
                $results[] = ['phone' => $phone, 'success' => $result['success'] ?? false];
            }
        }

        return [
            'status' => 'success',
            'sent_to' => count($results),
            'results' => $results,
        ];
    }

    protected function autoRespond(AiEvent $event): array
    {
        $tenant = $event->tenant;
        $phone = $event->payload['phone'] ?? null;
        $incomingMessage = $event->payload['message'] ?? '';

        $intent = $this->detectIntent($incomingMessage);
        $response = $this->generateAutoResponse($intent, $phone);

        $this->sendWhatsAppMessage($this->getTenantWebsite($tenant), $phone, $response);

        return [
            'status' => 'success',
            'response' => $response,
            'intent' => $intent,
        ];
    }

    protected function getTenantWebsite(Tenant $tenant): ?ConnectedWebsite
    {
        return $tenant->connectedWebsites()
            ->where('status', 'connected')
            ->whereNotNull('whatsapp_api_key')
            ->first();
    }

    protected function sendWhatsAppMessage(ConnectedWebsite $website, string $phone, string $message): array
    {
        $config = $website->getWhatsAppConfig();

        $response = Http::withHeaders([
            'Authorization' => 'Bearer '.$config['access_token'],
            'Content-Type' => 'application/json',
        ])->post('https://graph.facebook.com/v19.0/'.$config['business_account_id'].'/messages', [
            'messaging_product' => 'whatsapp',
            'to' => $phone,
            'text' => ['body' => $message],
        ]);

        if ($response->successful()) {
            return ['success' => true, 'response' => $response->json()];
        }

        Log::channel('ai')->error('WhatsApp API Error', [
            'phone' => $phone,
            'error' => $response->body(),
        ]);

        return ['success' => false, 'error' => $response->body()];
    }

    protected function sendMessageToPhone(string $phone, string $message): array
    {
        // Tenant-scoped lookup only — NEVER fall back to another tenant's
        // connected website credentials (cross-tenant isolation fix).
        $website = $this->website ?? ConnectedWebsite::where('tenant_id', $this->tenant->id)
            ->where('status', 'connected')
            ->whereNotNull('whatsapp_api_key')
            ->first();

        if (! $website) {
            return ['success' => false, 'error' => 'No WhatsApp configuration found'];
        }

        return $this->sendWhatsAppMessage($website, $phone, $message);
    }

    protected function searchProducts(AiEvent $event): array
    {
        $tenant = $event->tenant;
        $query = $event->payload['query'] ?? '';

        $products = $this->searchProductsInTenant($tenant, $query);

        $response = "Here are products matching your search for *{$query}*:\n\n";

        foreach (array_slice($products, 0, 5) as $product) {
            $response .= "📦 {$product['name']}\n";
            $response .= 'Price: ₦'.number_format($product['price'])."\n";
            if (! empty($product['url'])) {
                $response .= "Link: {$product['url']}\n";
            }
            $response .= "\n";
        }

        return [
            'status' => 'success',
            'response' => $response,
            'products_found' => count($products),
        ];
    }

    protected function recommendProducts(AiEvent $event): array
    {
        $tenant = $event->tenant;
        $phone = $event->payload['phone'] ?? null;
        $recommendationType = $event->payload['type'] ?? 'general';

        if (! $phone) {
            return ['status' => 'error', 'message' => 'Customer phone required'];
        }

        $customer = $this->getCustomerByPhone($tenant, $phone);
        if (! $customer) {
            return ['status' => 'error', 'message' => 'Customer not found'];
        }

        $recommendations = $this->getRecommendationsForCustomer($tenant, $customer['id'], 5);

        $response = "Hi! Here are some products we think you'll love:\n\n";

        foreach ($recommendations as $product) {
            $response .= "🎁 {$product['name']}\n";
            $response .= '₦'.number_format($product['price'])."\n";
            if (! empty($product['url'])) {
                $response .= "{$product['url']}\n";
            }
            $response .= "\n";
        }

        return [
            'status' => 'success',
            'response' => $response,
            'recommendations' => $recommendations,
        ];
    }

    protected function personalizeMessage(string $message, array $customer): string
    {
        $name = $customer['name'] ?? 'there';
        $purchaseHistory = $this->getCustomerPurchaseHistory($this->tenant ?? null, $customer['id'] ?? null);

        $message = str_replace('{name}', $name, $message);
        $message = str_replace('{total_purchases}', count($purchaseHistory), $message);

        return $message;
    }

    protected function generatePersonalizedMessage(string $trigger, array $customer): string
    {
        $name = $customer['name'] ?? 'there';
        $totalSpent = $customer['total_spent'] ?? 0;

        return match ($trigger) {
            'back_in_stock' => "Hi {$name}! Your favourite item is back in stock. Grab it before it sells out!",
            'price_reduced' => "Hi {$name}! Great news! The item you've been eyeing is now at a reduced price.",
            'low_stock' => "Hi {$name}! Head's up - an item you're interested in is running low on stock.",
            'birthday' => "Happy Birthday, {$name}! 🎉 Enjoy a special discount just for you.",
            'order_completed' => "Hi {$name}! Thank you for your order. We're preparing it for shipment.",
            'cart_abandoned' => "Hi {$name}! Left something behind? Complete your purchase now!",
            'new_product' => "Hi {$name}! New products just arrived that might interest you.",
            default => "Hi {$name}! How can we help you today?",
        };
    }

    protected function generateProductMessage(string $trigger, array $product): string
    {
        return match ($trigger) {
            'back_in_stock' => "Good news! {$product['name']} is back in stock. Order now!",
            'price_reduced' => "Price drop alert! {$product['name']} is now ₦".number_format($product['price']),
            'low_stock' => "Limited stock alert! Only {$product['stock_quantity']} left for {$product['name']}.",
            default => "Check out {$product['name']} - ₦".number_format($product['price']),
        };
    }

    protected function detectIntent(string $query): string
    {
        $query = strtolower($query);

        if (str_contains($query, 'search') || str_contains($query, 'find') || str_contains($query, 'show')) {
            return 'product_search';
        }

        if (str_contains($query, 'recommend') || str_contains($query, 'suggest') || str_contains($query, 'like')) {
            return 'recommendation';
        }

        if (str_contains($query, 'order') || str_contains($query, 'track') || str_contains($query, 'where')) {
            return 'order_tracking';
        }

        if (str_contains($query, 'help') || str_contains($query, 'support') || str_contains($query, 'issue')) {
            return 'support';
        }

        return 'general';
    }

    protected function generateAutoResponse(string $intent, ?string $phone = null): string
    {
        return match ($intent) {
            'product_search' => 'I can help you find products. What are you looking for?',
            'recommendation' => 'I can recommend products based on your preferences. What type of products are you interested in?',
            'order_tracking' => 'I can track your order. Please provide your order number.',
            'support' => 'I can help with: product inquiries, order issues, returns, and general support. What do you need assistance with?',
            default => 'How can I assist you today?',
        };
    }

    protected function generateConversationResponse(AiEvent $event, string $intent): array
    {
        $phone = $event->payload['phone'] ?? null;

        return match ($intent) {
            'product_search' => [
                'status' => 'success',
                'response' => 'I can help you find products. What are you looking for?',
                'phone' => $phone,
            ],
            'recommendation' => [
                'status' => 'success',
                'response' => 'I can recommend products based on your preferences. What type of products are you interested in?',
                'phone' => $phone,
            ],
            'order_tracking' => [
                'status' => 'success',
                'response' => 'I can track your order. Please provide your order number.',
                'phone' => $phone,
            ],
            default => [
                'status' => 'success',
                'response' => 'How can I assist you today?',
                'phone' => $phone,
            ],
        };
    }

    protected function trackOrder(AiEvent $event): array
    {
        $tenant = $event->tenant;
        $orderId = $event->payload['order_id'] ?? null;

        if (! $orderId) {
            return ['status' => 'error', 'message' => 'Order ID required'];
        }

        $order = $this->getOrderByTenant($tenant, $orderId);

        if (! $order) {
            return ['status' => 'error', 'message' => 'Order not found'];
        }

        $response = "Order #{$orderId} Status:\n";
        $response .= "Status: {$order['status']}\n";
        $response .= 'Total: ₦'.number_format($order['total'])."\n";
        $response .= "Date: {$order['created_at']}\n";

        return [
            'status' => 'success',
            'response' => $response,
            'order' => $order,
        ];
    }

    protected function provideSupport(AiEvent $event): array
    {
        return [
            'status' => 'success',
            'response' => 'I can help with: product inquiries, order issues, returns, and general support. What do you need assistance with?',
        ];
    }

    protected function getCustomersByAudience(Tenant $tenant, string $audience): array
    {
        if ($audience === 'all') {
            return $this->getAllCustomers($tenant);
        }

        return match ($audience) {
            'recent_buyers' => $this->getRecentBuyers($tenant),
            'inactive' => $this->getInactiveCustomers($tenant),
            'high_value' => $this->getHighValueCustomers($tenant),
            default => $this->getAllCustomers($tenant),
        };
    }

    protected function getAllCustomers(Tenant $tenant): array
    {
        return \App\Models\User::where('tenant_id', $tenant->id)
            ->whereNotNull('phone')
            ->get()
            ->map(fn ($user) => [
                'id' => $user->id,
                'name' => $user->name,
                'phone' => $user->phone,
                'email' => $user->email,
                'total_spent' => (float) $user->orders()->where('tenant_id', $tenant->id)->where('status', 'completed')->sum('total_amount'),
            ])
            ->toArray();
    }

    protected function getRecentBuyers(Tenant $tenant): array
    {
        $recentOrderUserIds = \Illuminate\Support\Facades\DB::table('orders')
            ->where('tenant_id', $tenant->id)
            ->where('status', 'completed')
            ->where('created_at', '>=', now()->subDays(30))
            ->distinct()
            ->pluck('user_id')
            ->toArray();

        return \App\Models\User::where('tenant_id', $tenant->id)
            ->whereIn('id', $recentOrderUserIds)
            ->whereNotNull('phone')
            ->get()
            ->map(fn ($user) => [
                'id' => $user->id,
                'name' => $user->name,
                'phone' => $user->phone,
                'email' => $user->email,
            ])
            ->toArray();
    }

    protected function getInactiveCustomers(Tenant $tenant): array
    {
        $lastOrderSubquery = \Illuminate\Support\Facades\DB::table('orders')
            ->where('tenant_id', $tenant->id)
            ->where('status', 'completed')
            ->select('user_id', \Illuminate\Support\Facades\DB::raw('MAX(created_at) as last_order_at'))
            ->groupBy('user_id');

        return \App\Models\User::where('tenant_id', $tenant->id)
            ->whereNotNull('phone')
            ->leftJoinSub($lastOrderSubquery, 'last_orders', function ($join) {
                $join->on('users.id', '=', 'last_orders.user_id');
            })
            ->where(function ($query) {
                $query->whereNull('last_orders.last_order_at')
                    ->orWhere('last_orders.last_order_at', '<', now()->subDays(60));
            })
            ->select('users.*')
            ->get()
            ->map(fn ($user) => [
                'id' => $user->id,
                'name' => $user->name,
                'phone' => $user->phone,
                'email' => $user->email,
            ])
            ->toArray();
    }

    protected function getHighValueCustomers(Tenant $tenant): array
    {
        $customerSpend = \Illuminate\Support\Facades\DB::table('orders')
            ->where('tenant_id', $tenant->id)
            ->where('status', 'completed')
            ->select('user_id', \Illuminate\Support\Facades\DB::raw('SUM(total_amount) as total_spent'))
            ->groupBy('user_id')
            ->havingRaw('SUM(total_amount) > 100000');

        return \App\Models\User::where('tenant_id', $tenant->id)
            ->whereNotNull('phone')
            ->joinSub($customerSpend, 'customer_totals', function ($join) {
                $join->on('users.id', '=', 'customer_totals.user_id');
            })
            ->select('users.*')
            ->get()
            ->map(fn ($user) => [
                'id' => $user->id,
                'name' => $user->name,
                'phone' => $user->phone,
                'email' => $user->email,
            ])
            ->toArray();
    }

    protected function getCustomerByPhone(Tenant $tenant, string $phone): ?array
    {
        $user = \App\Models\User::where('tenant_id', $tenant->id)
            ->where('phone', $phone)
            ->first();

        if (! $user) {
            return null;
        }

        return [
            'id' => $user->id,
            'name' => $user->name,
            'phone' => $user->phone,
            'email' => $user->email,
            'total_spent' => (float) $user->orders()->where('tenant_id', $tenant->id)->where('status', 'completed')->sum('total_amount'),
        ];
    }

    protected function getProductByTenant(Tenant $tenant, string $productId): ?array
    {
        $product = \App\Models\Product::where('tenant_id', $tenant->id)
            ->where(function ($query) use ($productId) {
                $query->where('id', $productId)
                    ->orWhere('sku', $productId)
                    ->orWhere('external_id', $productId);
            })
            ->first();

        if (! $product) {
            return null;
        }

        return [
            'id' => $product->id,
            'name' => $product->name,
            'price' => (float) $product->price,
            'stock_quantity' => $product->stock ?? 0,
            'sku' => $product->sku,
            'url' => $this->getTenantProductUrl($tenant, $product),
        ];
    }

    protected function searchProductsInTenant(Tenant $tenant, string $query): array
    {
        $products = \App\Models\Product::where('tenant_id', $tenant->id)
            ->where('status', 'active')
            ->where(function ($builder) use ($query) {
                $builder->where('name', 'like', "%{$query}%")
                    ->orWhere('description', 'like', "%{$query}%")
                    ->orWhere('category', 'like', "%{$query}%")
                    ->orWhere('tags', 'like', "%{$query}%")
                    ->orWhere('brand', 'like', "%{$query}%")
                    ->orWhere('sku', 'like', "%{$query}%");
            })
            ->limit(10)
            ->get();

        return $products->map(fn ($product) => [
            'id' => $product->id,
            'name' => $product->name,
            'price' => (float) $product->price,
            'currency' => $product->currency ?? 'NGN',
            'stock' => $product->stock ?? 0,
            'url' => $this->getTenantProductUrl($tenant, $product),
        ])->toArray();
    }

    protected function getRecommendationsForCustomer(Tenant $tenant, string $customerId, int $limit): array
    {
        $customer = \App\Models\User::where('tenant_id', $tenant->id)->find($customerId);

        if (! $customer) {
            return [];
        }

        // Get categories the customer has purchased from (tenant-scoped)
        $purchasedCategories = \Illuminate\Support\Facades\DB::table('order_items')
            ->join('products', function ($join) use ($tenant) {
                $join->on('order_items.product_id', '=', 'products.id')
                    ->where('products.tenant_id', $tenant->id);
            })
            ->where('order_items.tenant_id', $tenant->id)
            ->whereNotNull('products.category')
            ->distinct()
            ->pluck('products.category')
            ->toArray();

        $query = \App\Models\Product::where('tenant_id', $tenant->id)
            ->where('status', 'active')
            ->where('in_stock', true)
            ->where('stock', '>', 0);

        if (! empty($purchasedCategories)) {
            $query->whereIn('category', $purchasedCategories)
                ->orderByRaw('CASE category ' . collect($purchasedCategories)->map(fn($cat, $i) => "WHEN ? THEN " . (int)$i)->implode(' ') . ' END DESC', $purchasedCategories)
                ->orderByDesc('total_sold');
        } else {
            $query->orderByDesc('views');
        }

        return $query->limit($limit)
            ->get()
            ->map(fn ($product) => [
                'id' => $product->id,
                'name' => $product->name,
                'price' => (float) $product->price,
                'url' => $this->getTenantProductUrl($tenant, $product),
            ])
            ->toArray();
    }

    protected function getCustomerPurchaseHistory(Tenant $tenant, ?string $customerId): array
    {
        if (! $customerId) {
            return [];
        }

        return \Illuminate\Support\Facades\DB::table('orders')
            ->where('tenant_id', $tenant->id)
            ->where('user_id', $customerId)
            ->where('status', 'completed')
            ->orderByDesc('created_at')
            ->limit(20)
            ->get()
            ->map(fn ($order) => [
                'id' => $order->id,
                'total' => (float) $order->total_amount,
                'status' => $order->status,
                'created_at' => $order->created_at,
            ])
            ->toArray();
    }

    protected function getOrderByTenant(Tenant $tenant, string $orderId): ?array
    {
        $order = \Illuminate\Support\Facades\DB::table('orders')
            ->where('tenant_id', $tenant->id)
            ->where('id', $orderId)
            ->first();

        if (! $order) {
            return null;
        }

        return [
            'id' => $order->id,
            'status' => $order->status,
            'total' => (float) $order->total_amount,
            'created_at' => $order->created_at,
        ];
    }

    protected function getTenantProductUrl(Tenant $tenant, \App\Models\Product $product): string
    {
        if ($tenant->domain) {
            return rtrim($tenant->domain, '/').'/p/'.$product->slug;
        }

        return config('app.url').'/p/'.$product->slug;
    }
}
