<?php

namespace App\Services\AI\Tools\Concerns;

use App\Models\Product;
use App\Services\AI\Tools\ToolContext;
use App\Services\AI\Tools\ToolResult;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Milestone 7 — cart & checkout tool handlers (gap B12).
 *
 * Security invariants enforced here (in addition to the registry gate):
 *  - Every query is scoped to $ctx->tenant. The customer is resolved INSIDE
 *    that tenant (user_id/phone) — a foreign tenant's customer never resolves,
 *    and tenant_id is never taken from AI-supplied arguments.
 *  - create_checkout only writes a PENDING record (status
 *    awaiting_confirmation) holding a price/availability snapshot. It commits
 *    nothing and sends nothing.
 *  - confirm_checkout is a guarded state transition: it refuses to run without
 *    customer_confirmed=true (on top of the HIGH_RISK_WRITE approval gate),
 *    re-verifies stock/availability against LIVE data, and claims the checkout
 *    with an atomic conditional UPDATE inside a transaction so a retried or
 *    concurrent confirmation can never create a duplicate order.
 *  - Idempotency: add_to_cart keeps an optional replay marker (_idem) in the
 *    cart-item variants JSON; create_checkout uses the orders.idempotency_key
 *    unique column (race-safe) plus one-pending-checkout-per-cart reuse.
 */
trait HandlesCartTools
{
    protected function getCart(ToolContext $ctx, array $args): ToolResult
    {
        $resolved = $this->resolveCartCustomer($ctx, $args);
        if ($resolved instanceof ToolResult) {
            return $resolved;
        }

        $cart = $this->findActiveCart($ctx, $resolved);

        if (! $cart) {
            return ToolResult::success([
                'cart' => null,
                'item_count' => 0,
                'subtotal' => 0,
                'items' => [],
            ], 'No active cart for this customer.');
        }

        return ToolResult::success($this->cartPayload($ctx, $cart), 'Cart retrieved.');
    }

    protected function addToCart(ToolContext $ctx, array $args): ToolResult
    {
        $resolved = $this->resolveCartCustomer($ctx, $args);
        if ($resolved instanceof ToolResult) {
            return $resolved;
        }

        $product = $this->purchasableProduct($ctx, (int) $args['product_id']);
        if (! $product) {
            return ToolResult::error('PRODUCT_NOT_FOUND', 'That product is not available in this store.');
        }

        $quantity = min(100, max(1, (int) ($args['quantity'] ?? 1)));
        $key = isset($args['idempotency_key']) ? trim((string) $args['idempotency_key']) : null;

        $cart = $this->findActiveCart($ctx, $resolved) ?? $this->createActiveCart($ctx, $resolved);

        $line = DB::table('cart_items')
            ->where('cart_id', $cart->id)
            ->where('product_id', $product->id)
            ->first();

        if ($line) {
            $variants = $this->decodeJson($line->variants ?? null);

            if ($key !== null && ($variants['_idem'] ?? null) === $key) {
                $payload = $this->cartPayload($ctx, $cart);
                $payload['idempotent_replay'] = true;

                return ToolResult::success($payload, 'Duplicate add ignored (idempotency key matched an existing cart line).');
            }

            $newQuantity = (int) $line->quantity + $quantity;

            if ($shortage = $this->stockShortage($product, $newQuantity)) {
                return ToolResult::error('INSUFFICIENT_STOCK', "Cannot add {$product->name}: {$shortage}.");
            }

            if ($key !== null) {
                $variants['_idem'] = $key;
            }

            DB::table('cart_items')->where('id', $line->id)->update([
                'quantity' => $newQuantity,
                'unit_price' => $product->price,
                'variants' => $variants === [] ? null : json_encode($variants),
                'updated_at' => now(),
            ]);
        } else {
            if ($shortage = $this->stockShortage($product, $quantity)) {
                return ToolResult::error('INSUFFICIENT_STOCK', "Cannot add {$product->name}: {$shortage}.");
            }

            DB::table('cart_items')->insert([
                'cart_id' => $cart->id,
                'product_id' => $product->id,
                'quantity' => $quantity,
                'unit_price' => $product->price,
                'variants' => $key === null ? null : json_encode(['_idem' => $key]),
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }

        DB::table('carts')->where('id', $cart->id)->update(['updated_at' => now()]);

        return ToolResult::success(
            $this->cartPayload($ctx, $cart),
            "{$product->name} added to the customer's cart."
        );
    }

    protected function updateCart(ToolContext $ctx, array $args): ToolResult
    {
        $resolved = $this->resolveCartCustomer($ctx, $args);
        if ($resolved instanceof ToolResult) {
            return $resolved;
        }

        $cart = $this->findActiveCart($ctx, $resolved);
        if (! $cart) {
            return ToolResult::error('CART_NOT_FOUND', 'No active cart for this customer.');
        }

        $line = DB::table('cart_items')
            ->where('cart_id', $cart->id)
            ->where('product_id', (int) $args['product_id'])
            ->first();

        if (! $line) {
            return ToolResult::error('CART_ITEM_NOT_FOUND', 'That product is not in the customer cart.');
        }

        $product = $this->purchasableProduct($ctx, (int) $args['product_id']);
        if (! $product) {
            return ToolResult::error('PRODUCT_NOT_FOUND', 'That product is no longer available in this store.');
        }

        $quantity = min(100, max(1, (int) $args['quantity']));

        if ($shortage = $this->stockShortage($product, $quantity)) {
            return ToolResult::error('INSUFFICIENT_STOCK', "Cannot set quantity {$quantity} for {$product->name}: {$shortage}.");
        }

        DB::table('cart_items')->where('id', $line->id)->update([
            'quantity' => $quantity,
            'unit_price' => $product->price,
            'updated_at' => now(),
        ]);
        DB::table('carts')->where('id', $cart->id)->update(['updated_at' => now()]);

        return ToolResult::success($this->cartPayload($ctx, $cart), 'Cart quantity updated.');
    }

    protected function removeFromCart(ToolContext $ctx, array $args): ToolResult
    {
        $resolved = $this->resolveCartCustomer($ctx, $args);
        if ($resolved instanceof ToolResult) {
            return $resolved;
        }

        $cart = $this->findActiveCart($ctx, $resolved);
        if (! $cart) {
            return ToolResult::error('CART_NOT_FOUND', 'No active cart for this customer.');
        }

        $deleted = DB::table('cart_items')
            ->where('cart_id', $cart->id)
            ->where('product_id', (int) $args['product_id'])
            ->delete();

        if (! $deleted) {
            return ToolResult::error('CART_ITEM_NOT_FOUND', 'That product is not in the customer cart.');
        }

        DB::table('carts')->where('id', $cart->id)->update(['updated_at' => now()]);

        return ToolResult::success($this->cartPayload($ctx, $cart), 'Product removed from the customer cart.');
    }

    protected function getCheckoutSummary(ToolContext $ctx, array $args): ToolResult
    {
        if (! empty($args['checkout_id'])) {
            $order = DB::table('orders')
                ->where('tenant_id', $ctx->tenant->id)
                ->where('id', (int) $args['checkout_id'])
                ->first();

            if (! $order || ! in_array($order->status, ['awaiting_confirmation', 'pending'], true)) {
                return ToolResult::error('CHECKOUT_NOT_FOUND', 'No prepared checkout with this id in this store.');
            }

            return ToolResult::success($this->checkoutPayload($order), 'Checkout summary retrieved.');
        }

        $resolved = $this->resolveCartCustomer($ctx, $args);
        if ($resolved instanceof ToolResult) {
            return $resolved;
        }

        $cart = $this->findActiveCart($ctx, $resolved);

        if (! $cart) {
            return ToolResult::error('CART_NOT_FOUND', 'No active cart for this customer.');
        }

        $payload = $this->cartPayload($ctx, $cart);

        $allAvailable = true;
        foreach ($payload['items'] as $item) {
            if (($item['available'] ?? false) !== true) {
                $allAvailable = false;
                break;
            }
        }
        $payload['all_available'] = $allAvailable;

        return ToolResult::success($payload, 'Checkout summary computed from live cart prices.');
    }

    protected function createCheckout(ToolContext $ctx, array $args): ToolResult
    {
        $resolved = $this->resolveCartCustomer($ctx, $args);
        if ($resolved instanceof ToolResult) {
            return $resolved;
        }

        $key = isset($args['idempotency_key']) ? trim((string) $args['idempotency_key']) : null;
        $rawChannel = (string) ($args['channel'] ?? 'whatsapp');
        $channel = in_array($rawChannel, ['whatsapp', 'website', 'pos'], true)
            ? $rawChannel
            : 'whatsapp';

        // (a) Explicit idempotency key — a retried prepare never duplicates.
        if ($key !== null) {
            $replay = DB::table('orders')
                ->where('tenant_id', $ctx->tenant->id)
                ->where('idempotency_key', $key)
                ->first();

            if ($replay) {
                return ToolResult::success(
                    $this->checkoutPayload($replay) + ['idempotent_replay' => true],
                    'A checkout was already prepared for this idempotency key.'
                );
            }
        }

        $cart = $this->findActiveCart($ctx, $resolved);
        if (! $cart) {
            return ToolResult::error('CART_NOT_FOUND', 'No active cart for this customer.');
        }

        // (b) One pending checkout per cart — a second prepare reuses it.
        $pending = $this->pendingCheckoutForCart($ctx, (int) $cart->id);
        if ($pending) {
            return ToolResult::success(
                $this->checkoutPayload($pending) + ['reused_pending_checkout' => true],
                'A pending checkout already exists for this cart.'
            );
        }

        $payload = $this->cartPayload($ctx, $cart);
        $availableItems = array_values(array_filter($payload['items'], fn ($i) => ($i['available'] ?? false) === true));
        $excluded = array_values(array_filter($payload['items'], fn ($i) => ($i['available'] ?? false) !== true));

        if ($availableItems === []) {
            return ToolResult::error('EMPTY_CART', 'The customer cart has no purchasable items.');
        }

        $subtotal = round(array_sum(array_column($availableItems, 'line_total')), 2);
        $now = now();
        $uid = (string) Str::uuid();

        $metadata = [
            'cart_id' => $cart->id,
            'items' => $availableItems,
            'excluded_items' => $excluded,
            'channel' => $channel,
            'confirmation_required' => true,
            'created_by_tool' => 'create_checkout',
            'created_by_worker' => $ctx->workerType,
        ];

        try {
            DB::table('orders')->insert([
                'uid' => $uid,
                'tenant_id' => $ctx->tenant->id,
                'user_id' => $cart->user_id,
                'status' => 'awaiting_confirmation',
                'subtotal' => $subtotal,
                'shipping' => 0,
                'tax' => 0,
                'total_amount' => $subtotal,
                'currency' => $payload['currency'] ?? 'USD',
                'source' => $channel,
                'metadata' => json_encode($metadata),
                'idempotency_key' => $key,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        } catch (QueryException) {
            // Unique (tenant_id, idempotency_key) collision: a concurrent
            // request prepared this checkout first — return that one.
            $existing = $key !== null
                ? DB::table('orders')->where('tenant_id', $ctx->tenant->id)->where('idempotency_key', $key)->first()
                : null;

            if ($existing) {
                return ToolResult::success(
                    $this->checkoutPayload($existing) + ['idempotent_replay' => true],
                    'A checkout was already prepared for this idempotency key.'
                );
            }

            return ToolResult::error('CHECKOUT_CONFLICT', 'The checkout could not be prepared due to a concurrent request. Retry with the same idempotency_key.');
        }

        $order = DB::table('orders')->where('tenant_id', $ctx->tenant->id)->where('uid', $uid)->first();

        // Thread lifecycle: prepared checkout → CHECKOUT_PENDING (only for
        // the server-derived conversation; human-controlled threads skipped).
        app(\App\Services\WhatsApp\WhatsAppConversationService::class)
            ->markCheckoutPending($ctx->tenant, $ctx->conversationPhone);

        return ToolResult::success(
            $this->checkoutPayload($order) + ['excluded_items' => $excluded],
            'Checkout prepared and pending. NO order has been placed — the customer must explicitly confirm before confirm_checkout.'
        );
    }

    protected function confirmCheckout(ToolContext $ctx, array $args): ToolResult
    {
        $checkoutId = (int) $args['checkout_id'];
        $order = DB::table('orders')
            ->where('tenant_id', $ctx->tenant->id)
            ->where('id', $checkoutId)
            ->first();

        if (! $order) {
            return ToolResult::error('CHECKOUT_NOT_FOUND', 'No prepared checkout with this id in this store.');
        }

        if ($order->status !== 'awaiting_confirmation') {
            return in_array($order->status, ['pending', 'processing', 'completed', 'delivered'], true)
                ? ToolResult::success([
                    'order_id' => $order->id,
                    'order_number' => $order->order_number,
                    'status' => $order->status,
                    'already_confirmed' => true,
                ], 'This checkout was already confirmed — no duplicate order was created.')
                : ToolResult::error('CHECKOUT_NOT_ACTIVE', "Checkout is '{$order->status}' and cannot be confirmed.");
        }

        // Explicit customer confirmation is mandatory — a model plan, an
        // implied consent, or a repeated call never substitutes for it.
        if (($args['customer_confirmed'] ?? null) !== true) {
            return ToolResult::error(
                'CONFIRMATION_REQUIRED',
                'The customer has not explicitly confirmed this order summary. Ask for confirmation, then call again with customer_confirmed=true. No order has been placed.'
            );
        }

        $meta = $this->decodeJson($order->metadata);
        $items = is_array($meta['items'] ?? null) ? $meta['items'] : [];

        if ($items === []) {
            return ToolResult::error('CHECKOUT_INVALID', 'The prepared checkout has no line items and cannot be confirmed.');
        }

        // Re-verify availability against LIVE data right before committing.
        $problems = [];
        foreach ($items as $item) {
            $product = $this->purchasableProduct($ctx, (int) ($item['product_id'] ?? 0));

            if (! $product) {
                $problems[] = ['product_id' => (int) ($item['product_id'] ?? 0), 'name' => $item['name'] ?? null, 'reason' => 'unavailable'];
                continue;
            }

            if ($shortage = $this->stockShortage($product, max(1, (int) ($item['quantity'] ?? 1)))) {
                $problems[] = ['product_id' => $product->id, 'name' => $product->name, 'reason' => $shortage];
            }
        }

        if ($problems !== []) {
            return ToolResult::error('STOCK_UNAVAILABLE', 'Checkout cannot be confirmed — availability changed: '.json_encode($problems));
        }

        // Atomic claim: exactly one confirm can move awaiting_confirmation
        // -> pending, so retried or concurrent confirms never double-create.
        $now = now();
        $orderNumber = 'ORD-'.$now->format('ymd').'-'.str_pad((string) $order->id, 5, '0', STR_PAD_LEFT);

        $claimed = DB::transaction(function () use ($order, $meta, $items, $ctx, $now, $orderNumber) {
            $didClaim = DB::table('orders')
                ->where('tenant_id', $ctx->tenant->id)
                ->where('id', $order->id)
                ->where('status', 'awaiting_confirmation')
                ->update([
                    'status' => 'pending',
                    'order_number' => $orderNumber,
                    'metadata' => json_encode(array_merge($meta, [
                        'confirmed_at' => $now->toIso8601String(),
                        'confirmed_via' => 'ai_tool',
                        'confirmed_by_worker' => $ctx->workerType,
                    ])),
                    'updated_at' => $now,
                ]);

            if ($didClaim === 0) {
                return false;
            }

            foreach ($items as $item) {
                $unit = (float) ($item['unit_price'] ?? 0);
                $qty = max(1, (int) ($item['quantity'] ?? 1));

                DB::table('order_items')->insert([
                    'uid' => (string) Str::uuid(),
                    'tenant_id' => $ctx->tenant->id,
                    'order_id' => $order->id,
                    'product_id' => (int) ($item['product_id'] ?? 0),
                    'quantity' => $qty,
                    'unit_price' => $unit,
                    'total_price' => round($unit * $qty, 2),
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
            }

            if (! empty($meta['cart_id'])) {
                DB::table('carts')
                    ->where('tenant_id', $ctx->tenant->id)
                    ->where('id', (int) $meta['cart_id'])
                    ->update(['status' => 'converted', 'updated_at' => $now]);
            }

            return true;
        });

        if (! $claimed) {
            $fresh = DB::table('orders')->where('tenant_id', $ctx->tenant->id)->where('id', $order->id)->first();

            return ToolResult::success([
                'order_id' => $order->id,
                'order_number' => $fresh?->order_number,
                'status' => $fresh?->status,
                'already_confirmed' => true,
            ], 'This checkout was already confirmed — no duplicate order was created.');
        }

        // Thread lifecycle: confirmed order → ORDER_COMPLETED (only for the
        // server-derived conversation; human-controlled threads skipped).
        // The ORDER itself remains authoritative in the commerce tables.
        app(\App\Services\WhatsApp\WhatsAppConversationService::class)
            ->markOrderCompleted($ctx->tenant, $ctx->conversationPhone);

        return ToolResult::success([
            'order_id' => $order->id,
            'order_number' => $orderNumber,
            'status' => 'pending',
            'total' => (float) $order->total_amount,
            'currency' => $order->currency,
            'item_count' => count($items),
        ], 'Order placed after explicit customer confirmation. It is now pending merchant fulfilment.');
    }

    /**
     * Resolve the verified customer INSIDE the tenant. Returns the user id or
     * a ToolResult error — never trusts AI-supplied tenant identifiers.
     *
     * @return int|ToolResult
     */
    protected function resolveCartCustomer(ToolContext $ctx, array $args)
    {
        if (! empty($args['user_id'])) {
            $userId = (int) $args['user_id'];

            $belongs = DB::table('users')
                ->where('tenant_id', $ctx->tenant->id)
                ->where('id', $userId)
                ->exists();

            return $belongs
                ? $userId
                : ToolResult::error('CUSTOMER_NOT_FOUND', 'No customer with this id belongs to this store.');
        }

        if (! empty($args['phone'])) {
            $phone = preg_replace('/[^0-9+]/', '', (string) $args['phone']);

            $userId = DB::table('users')
                ->where('tenant_id', $ctx->tenant->id)
                ->where('phone', $phone)
                ->value('id');

            return $userId
                ? (int) $userId
                : ToolResult::error('CUSTOMER_NOT_FOUND', 'No customer with this phone belongs to this store.');
        }

        return ToolResult::error('CUSTOMER_REQUIRED', 'Provide the customer user_id or phone so the cart can be resolved.');
    }

    protected function findActiveCart(ToolContext $ctx, int $userId): ?object
    {
        return DB::table('carts')
            ->where('tenant_id', $ctx->tenant->id)
            ->where('user_id', $userId)
            ->where('status', 'active')
            ->orderByDesc('updated_at')
            ->first();
    }

    protected function createActiveCart(ToolContext $ctx, int $userId): object
    {
        DB::table('carts')->insert([
            'uid' => (string) Str::uuid(),
            'tenant_id' => $ctx->tenant->id,
            'user_id' => $userId,
            'status' => 'active',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return $this->findActiveCart($ctx, $userId);
    }

    protected function pendingCheckoutForCart(ToolContext $ctx, int $cartId): ?object
    {
        $rows = DB::table('orders')
            ->where('tenant_id', $ctx->tenant->id)
            ->where('status', 'awaiting_confirmation')
            ->orderByDesc('id')
            ->limit(100)
            ->get();

        foreach ($rows as $row) {
            $meta = $this->decodeJson($row->metadata);
            if ((int) ($meta['cart_id'] ?? 0) === $cartId) {
                return $row;
            }
        }

        return null;
    }

    protected function purchasableProduct(ToolContext $ctx, int $productId): ?Product
    {
        return Product::forTenant($ctx->tenant->id)
            ->where('status', 'active')
            ->find($productId);
    }

    /** Human-readable shortage reason, or null when the quantity is allowed. */
    protected function stockShortage(Product $product, int $quantity): ?string
    {
        if ($product->backorders_allowed) {
            return null;
        }

        if (! $product->in_stock || (int) $product->stock <= 0) {
            return 'the product is out of stock';
        }

        if ((int) $product->stock < $quantity) {
            return 'only '.$product->stock.' unit(s) left in stock';
        }

        return null;
    }

    protected function decodeJson(mixed $value): array
    {
        if (is_string($value)) {
            return json_decode($value, true) ?: [];
        }

        return is_array($value) ? $value : [];
    }

    protected function cartPayload(ToolContext $ctx, ?object $cart): array
    {
        if (! $cart) {
            return ['cart_id' => null, 'status' => null, 'item_count' => 0, 'subtotal' => 0, 'currency' => 'USD', 'items' => []];
        }

        $items = [];
        $subtotal = 0.0;
        $currency = 'USD';

        $lines = DB::table('cart_items')->where('cart_id', $cart->id)->orderBy('id')->get();

        foreach ($lines as $line) {
            $product = $line->product_id
                ? Product::forTenant($ctx->tenant->id)->find($line->product_id)
                : null;

            if (! $product) {
                $items[] = [
                    'product_id' => $line->product_id,
                    'name' => null,
                    'quantity' => (int) $line->quantity,
                    'available' => false,
                    'unavailable_reason' => 'product_removed',
                ];
                continue;
            }

            $available = $product->status === 'active'
                && ($product->backorders_allowed
                    || ($product->in_stock && (int) $product->stock >= (int) $line->quantity));

            $unit = (float) $product->price;
            $lineTotal = round($unit * (int) $line->quantity, 2);

            $items[] = [
                'product_id' => $product->id,
                'name' => $product->name,
                'quantity' => (int) $line->quantity,
                'unit_price' => $unit,
                'line_total' => $lineTotal,
                'in_stock' => (bool) $product->in_stock,
                'available' => $available,
            ];

            if ($available) {
                $subtotal += $lineTotal;
                $currency = $product->currency ?: 'USD';
            }
        }

        return [
            'cart_id' => $cart->id,
            'status' => $cart->status,
            'item_count' => count($items),
            'subtotal' => round($subtotal, 2),
            'currency' => $currency,
            'items' => $items,
        ];
    }

    protected function checkoutPayload(?object $order): array
    {
        if (! $order) {
            return [];
        }

        $meta = $this->decodeJson($order->metadata);

        return [
            'checkout_id' => $order->id,
            'status' => $order->status,
            'subtotal' => (float) $order->subtotal,
            'shipping' => (float) $order->shipping,
            'tax' => (float) $order->tax,
            'total' => (float) $order->total_amount,
            'currency' => $order->currency,
            'items' => $meta['items'] ?? [],
            'confirmation_required' => $order->status === 'awaiting_confirmation',
        ];
    }
}





