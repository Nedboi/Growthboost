<?php

namespace Tests\Feature;

use App\Models\Product;
use App\Models\Tenant;
use App\Models\User;
use App\Services\AI\Tools\ToolContext;
use App\Services\AI\Tools\ToolPermission;
use App\Services\AI\Tools\ToolRegistry;
use App\Services\AI\Tools\ToolRisk;
use App\Services\AI\Workforce\WorkerSettingsService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Milestone 7 — controlled cart & checkout tools with explicit customer
 * confirmation and idempotency keys (gap B12).
 *
 * Verifies: tenant-scoped cart resolution, cart mutations, idempotent add,
 * checkout snapshot without commitment, mandatory customer confirmation,
 * live re-verification at confirm, duplicate-order prevention (idempotent
 * confirm), approval gating, and permission/tenant denial.
 */
class AiM7CartCheckoutTest extends TestCase
{
    use RefreshDatabase;

    private Tenant $tenantA;

    private Tenant $tenantB;

    private User $customerA;

    private User $customerB;

    protected function setUp(): void
    {
        parent::setUp();

        $this->tenantA = Tenant::create([
            'company_name' => 'M7 Store A',
            'subdomain' => 'm7-a-'.uniqid(),
            'domain' => 'm7-a-'.uniqid().'.example.com',
        ]);

        $this->tenantB = Tenant::create([
            'company_name' => 'M7 Store B',
            'subdomain' => 'm7-b-'.uniqid(),
            'domain' => 'm7-b-'.uniqid().'.example.com',
        ]);

        $this->customerA = User::create([
            'tenant_id' => $this->tenantA->id,
            'name' => 'Customer A',
            'email' => 'm7-a-'.uniqid().'@example.com',
            'phone' => '+15557000001',
            'password' => bcrypt('password'),
        ]);

        $this->customerB = User::create([
            'tenant_id' => $this->tenantB->id,
            'name' => 'Customer B',
            'email' => 'm7-b-'.uniqid().'@example.com',
            'phone' => '+15557000002',
            'password' => bcrypt('password'),
        ]);
    }

    private function makeProduct(Tenant $tenant, array $overrides = []): Product
    {
        return Product::create(array_merge([
            'tenant_id' => $tenant->id,
            'name' => 'M7 Coffee Beans',
            'slug' => 'm7-coffee-'.uniqid(),
            'price' => 250,
            'stock' => 10,
            'in_stock' => true,
            'status' => 'active',
        ], $overrides));
    }

    private function ctx(string $worker = 'whatsapp-commerce-worker', ?Tenant $tenant = null): ToolContext
    {
        return new ToolContext($tenant ?? $this->tenantA, $worker);
    }

    private function reg(): ToolRegistry
    {
        return app(ToolRegistry::class);
    }

    public function test_registry_exposes_seven_cart_and_checkout_tools(): void
    {
        $names = array_column($this->reg()->all(), 'name');

        foreach (['get_cart', 'add_to_cart', 'update_cart', 'remove_from_cart',
            'get_checkout_summary', 'create_checkout', 'confirm_checkout'] as $tool) {
            $this->assertContains($tool, $names);
        }

        // confirm_checkout must be the strongest gate in the group.
        $confirm = $this->reg()->get('confirm_checkout');
        $this->assertSame(ToolRisk::HIGH_RISK_WRITE, $confirm->risk);
        $this->assertSame(ToolPermission::MANAGE_CART, $confirm->permission);

        // Cart mutations are reversible internal writes only.
        $add = $this->reg()->get('add_to_cart');
        $this->assertSame(ToolRisk::LOW_RISK_WRITE, $add->risk);
    }

    public function test_add_and_get_cart_roundtrip(): void
    {
        $product = $this->makeProduct($this->tenantA);

        $add = $this->reg()->execute($this->ctx(), 'add_to_cart', [
            'user_id' => $this->customerA->id,
            'product_id' => $product->id,
            'quantity' => 2,
        ]);

        $this->assertTrue($add['success']);
        $this->assertSame(2, $add['data']['items'][0]['quantity']);
        $this->assertSame(500.0, $add['data']['subtotal']);

        $cart = $this->reg()->execute($this->ctx(), 'get_cart', ['user_id' => $this->customerA->id]);

        $this->assertTrue($cart['success']);
        $this->assertSame($product->id, $cart['data']['items'][0]['product_id']);
        // No internal fields leak into the cart projection.
        $this->assertArrayNotHasKey('min_stock', $cart['data']['items'][0]);
        $this->assertArrayNotHasKey('cost_price', $cart['data']['items'][0]);
    }

    public function test_cart_tools_resolve_customer_inside_tenant_only(): void
    {
        $product = $this->makeProduct($this->tenantA);

        // Tenant A context cannot act on tenant B's customer.
        $add = $this->reg()->execute($this->ctx(), 'add_to_cart', [
            'user_id' => $this->customerB->id,
            'product_id' => $product->id,
        ]);

        $this->assertFalse($add['success']);
        $this->assertSame('CUSTOMER_NOT_FOUND', $add['error_code']);

        // Same for phone resolution.
        $cart = $this->reg()->execute($this->ctx(), 'get_cart', ['phone' => '+15557000002']);

        $this->assertFalse($cart['success']);
        $this->assertSame('CUSTOMER_NOT_FOUND', $cart['error_code']);

        // And no identifier at all is rejected outright.
        $anon = $this->reg()->execute($this->ctx(), 'get_cart', []);
        $this->assertSame('CUSTOMER_REQUIRED', $anon['error_code']);
    }

    public function test_add_to_cart_idempotency_key_prevents_duplicate_adds(): void
    {
        $product = $this->makeProduct($this->tenantA);

        $first = $this->reg()->execute($this->ctx(), 'add_to_cart', [
            'user_id' => $this->customerA->id,
            'product_id' => $product->id,
            'idempotency_key' => 'm7-key-1',
        ]);
        $this->assertTrue($first['success']);

        // Retry with the same key: quantity must NOT double.
        $retry = $this->reg()->execute($this->ctx(), 'add_to_cart', [
            'user_id' => $this->customerA->id,
            'product_id' => $product->id,
            'idempotency_key' => 'm7-key-1',
        ]);

        $this->assertTrue($retry['success']);
        $this->assertTrue($retry['data']['idempotent_replay']);
        $this->assertSame(1, $retry['data']['items'][0]['quantity']);

        $this->assertSame(1, DB::table('cart_items')->count());
    }

    public function test_update_and_remove_cart_item(): void
    {
        $product = $this->makeProduct($this->tenantA);

        $this->reg()->execute($this->ctx(), 'add_to_cart', [
            'user_id' => $this->customerA->id,
            'product_id' => $product->id,
            'quantity' => 2,
        ]);

        $update = $this->reg()->execute($this->ctx(), 'update_cart', [
            'user_id' => $this->customerA->id,
            'product_id' => $product->id,
            'quantity' => 5,
        ]);
        $this->assertTrue($update['success']);
        $this->assertSame(5, $update['data']['items'][0]['quantity']);

        $remove = $this->reg()->execute($this->ctx(), 'remove_from_cart', [
            'user_id' => $this->customerA->id,
            'product_id' => $product->id,
        ]);
        $this->assertTrue($remove['success']);
        $this->assertSame(0, $remove['data']['item_count']);
        $this->assertSame(0, DB::table('cart_items')->count());
    }

    public function test_add_to_cart_rejects_insufficient_stock(): void
    {
        $product = $this->makeProduct($this->tenantA, ['stock' => 2]);

        $result = $this->reg()->execute($this->ctx(), 'add_to_cart', [
            'user_id' => $this->customerA->id,
            'product_id' => $product->id,
            'quantity' => 5,
        ]);

        $this->assertFalse($result['success']);
        $this->assertSame('INSUFFICIENT_STOCK', $result['error_code']);
        $this->assertSame(0, DB::table('cart_items')->count());
    }

    public function test_create_checkout_snapshots_without_placing_order(): void
    {
        $product = $this->makeProduct($this->tenantA);

        $this->reg()->execute($this->ctx(), 'add_to_cart', [
            'user_id' => $this->customerA->id,
            'product_id' => $product->id,
            'quantity' => 2,
        ]);

        $checkout = $this->reg()->execute($this->ctx(), 'create_checkout', [
            'user_id' => $this->customerA->id,
            'idempotency_key' => 'm7-checkout-1',
        ]);

        $this->assertTrue($checkout['success']);
        $this->assertSame('awaiting_confirmation', $checkout['data']['status']);
        $this->assertTrue($checkout['data']['confirmation_required']);
        $this->assertSame(500.0, $checkout['data']['total']);

        // No order was placed — the only order row IS the pending checkout.
        $this->assertSame(1, DB::table('orders')->count());
        $this->assertSame(0, DB::table('order_items')->count());
        $this->assertSame('awaiting_confirmation', DB::table('orders')->value('status'));

        // A second prepare with the same key returns the same checkout.
        $retry = $this->reg()->execute($this->ctx(), 'create_checkout', [
            'user_id' => $this->customerA->id,
            'idempotency_key' => 'm7-checkout-1',
        ]);

        $this->assertTrue($retry['success']);
        $this->assertTrue($retry['data']['idempotent_replay']);
        $this->assertSame($checkout['data']['checkout_id'], $retry['data']['checkout_id']);
        $this->assertSame(1, DB::table('orders')->count());
    }

    public function test_confirm_checkout_requires_explicit_customer_confirmation(): void
    {
        $product = $this->makeProduct($this->tenantA);

        $this->reg()->execute($this->ctx(), 'add_to_cart', [
            'user_id' => $this->customerA->id,
            'product_id' => $product->id,
        ]);

        $checkout = $this->reg()->execute($this->ctx(), 'create_checkout', [
            'user_id' => $this->customerA->id,
        ]);
        $checkoutId = $checkout['data']['checkout_id'];

        // customer_confirmed=false: nothing may be committed.
        $denied = $this->reg()->execute($this->ctx(), 'confirm_checkout', [
            'checkout_id' => $checkoutId,
            'customer_confirmed' => false,
        ]);

        $this->assertFalse($denied['success']);
        $this->assertSame('CONFIRMATION_REQUIRED', $denied['error_code']);
        $this->assertSame(0, DB::table('order_items')->count());
        $this->assertSame('awaiting_confirmation', DB::table('orders')->find($checkoutId)->status);

        // Missing customer_confirmed entirely is rejected by schema validation.
        $missing = $this->reg()->execute($this->ctx(), 'confirm_checkout', ['checkout_id' => $checkoutId]);
        $this->assertSame('INVALID_INPUT', $missing['error_code']);
    }

    public function test_confirm_checkout_places_order_once_and_is_idempotent(): void
    {
        $product = $this->makeProduct($this->tenantA);

        $this->reg()->execute($this->ctx(), 'add_to_cart', [
            'user_id' => $this->customerA->id,
            'product_id' => $product->id,
            'quantity' => 2,
        ]);

        $checkout = $this->reg()->execute($this->ctx(), 'create_checkout', [
            'user_id' => $this->customerA->id,
        ]);
        $checkoutId = $checkout['data']['checkout_id'];

        $confirmed = $this->reg()->execute($this->ctx(), 'confirm_checkout', [
            'checkout_id' => $checkoutId,
            'customer_confirmed' => true,
        ]);

        $this->assertTrue($confirmed['success']);
        $this->assertSame('pending', $confirmed['data']['status']);
        $this->assertNotEmpty($confirmed['data']['order_number']);
        $this->assertSame(1, DB::table('order_items')->count());
        $this->assertSame('converted', DB::table('carts')->where('tenant_id', $this->tenantA->id)->value('status'));

        // Retrying confirm NEVER creates a duplicate order.
        $retry = $this->reg()->execute($this->ctx(), 'confirm_checkout', [
            'checkout_id' => $checkoutId,
            'customer_confirmed' => true,
        ]);

        $this->assertTrue($retry['success']);
        $this->assertTrue($retry['data']['already_confirmed']);
        $this->assertSame(1, DB::table('orders')->count());
        $this->assertSame(1, DB::table('order_items')->count());
    }

    public function test_confirm_checkout_revalidates_stock_before_committing(): void
    {
        $product = $this->makeProduct($this->tenantA, ['stock' => 5]);

        $this->reg()->execute($this->ctx(), 'add_to_cart', [
            'user_id' => $this->customerA->id,
            'product_id' => $product->id,
            'quantity' => 2,
        ]);

        $checkout = $this->reg()->execute($this->ctx(), 'create_checkout', [
            'user_id' => $this->customerA->id,
        ]);
        $checkoutId = $checkout['data']['checkout_id'];

        // Stock runs out between prepare and confirm.
        DB::table('products')->where('id', $product->id)->update(['stock' => 0, 'in_stock' => false]);

        $denied = $this->reg()->execute($this->ctx(), 'confirm_checkout', [
            'checkout_id' => $checkoutId,
            'customer_confirmed' => true,
        ]);

        $this->assertFalse($denied['success']);
        $this->assertSame('STOCK_UNAVAILABLE', $denied['error_code']);
        $this->assertSame(0, DB::table('order_items')->count());
        // Checkout stays pending — the merchant can resolve and retry later.
        $this->assertSame('awaiting_confirmation', DB::table('orders')->find($checkoutId)->status);
    }

    public function test_confirm_checkout_is_denied_for_foreign_tenant(): void
    {
        $product = $this->makeProduct($this->tenantA);

        $this->reg()->execute($this->ctx(), 'add_to_cart', [
            'user_id' => $this->customerA->id,
            'product_id' => $product->id,
        ]);

        $checkout = $this->reg()->execute($this->ctx(), 'create_checkout', [
            'user_id' => $this->customerA->id,
        ]);

        // Tenant B context must not see or confirm tenant A's checkout.
        $foreign = $this->reg()->execute($this->ctx('whatsapp-commerce-worker', $this->tenantB), 'confirm_checkout', [
            'checkout_id' => $checkout['data']['checkout_id'],
            'customer_confirmed' => true,
        ]);

        $this->assertFalse($foreign['success']);
        $this->assertSame('CHECKOUT_NOT_FOUND', $foreign['error_code']);
        $this->assertSame('awaiting_confirmation', DB::table('orders')->find($checkout['data']['checkout_id'])->status);
        $this->assertSame(0, DB::table('order_items')->count());
    }

    public function test_confirm_checkout_honours_worker_approval_mode(): void
    {
        $product = $this->makeProduct($this->tenantA);

        $this->reg()->execute($this->ctx(), 'add_to_cart', [
            'user_id' => $this->customerA->id,
            'product_id' => $product->id,
        ]);

        $checkout = $this->reg()->execute($this->ctx(), 'create_checkout', [
            'user_id' => $this->customerA->id,
        ]);
        $checkoutId = $checkout['data']['checkout_id'];

        // Merchant keeps the worker in approval mode: the registry blocks the
        // confirm before the handler ever runs.
        app(WorkerSettingsService::class)
            ->setMode($this->tenantA, 'whatsapp-commerce-worker', WorkerSettingsService::MODE_APPROVAL_REQUIRED);

        $gated = $this->reg()->execute($this->ctx(), 'confirm_checkout', [
            'checkout_id' => $checkoutId,
            'customer_confirmed' => true,
        ]);

        $this->assertFalse($gated['success']);
        $this->assertSame('approval_required', $gated['error_code']);
        $this->assertNotEmpty($gated['approval_id']);
        $this->assertSame(0, DB::table('order_items')->count());
        $this->assertSame('awaiting_confirmation', DB::table('orders')->find($checkoutId)->status);
    }

    public function test_cart_tools_denied_without_manage_cart_permission(): void
    {
        $product = $this->makeProduct($this->tenantA);

        $denied = $this->reg()->execute($this->ctx('inventory-worker'), 'add_to_cart', [
            'user_id' => $this->customerA->id,
            'product_id' => $product->id,
        ]);

        $this->assertFalse($denied['success']);
        $this->assertSame('PERMISSION_DENIED', $denied['error_code']);
        $this->assertSame(0, DB::table('carts')->count());

        $confirmDenied = $this->reg()->execute($this->ctx('inventory-worker'), 'confirm_checkout', [
            'checkout_id' => 1,
            'customer_confirmed' => true,
        ]);
        $this->assertSame('PERMISSION_DENIED', $confirmDenied['error_code']);
    }
}



