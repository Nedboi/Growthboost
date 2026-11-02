<?php

namespace App\Services\AI\Tools\Concerns;

use App\Services\AI\Tools\ToolContext;
use App\Services\AI\Tools\ToolPermission;
use App\Services\AI\Tools\ToolRisk;

/**
 * Milestone 7 — cart & checkout tool registrations (gap B12).
 *
 * Risk classification:
 *  - Reads (get_cart, get_checkout_summary): READ.
 *  - Reversible cart mutations (add/update/remove): LOW_RISK_WRITE — internal
 *    cart state only; nothing is committed or sent.
 *  - create_checkout: LOW_RISK_WRITE — writes a PENDING checkout record with a
 *    snapshot; commits nothing. (Also guarded per-cart/idempotency-key reuse.)
 *  - confirm_checkout: HIGH_RISK_WRITE — approval unless the tenant put the
 *    worker in AUTO mode, AND the handler additionally refuses to run without
 *    an explicit customer_confirmed=true argument and live re-verification.
 */
trait RegistersCartTools
{
    protected function registerCartTools(): void
    {
        $customerKeys = ['user_id' => ['type' => 'integer'], 'phone' => ['type' => 'string']];

        $this->register('get_cart', "Get the customer's active cart with live prices and availability.", 'commerce',
            ['type' => 'object', 'properties' => $customerKeys],
            ToolPermission::MANAGE_CART, ToolRisk::READ,
            fn (ToolContext $c, array $a) => $this->getCart($c, $a));

        $this->register('add_to_cart', 'Add a product to the customer cart or increase its quantity. Reversible. An optional idempotency_key makes retries safe.', 'commerce',
            ['type' => 'object', 'required' => ['product_id'], 'properties' => [
                'product_id' => ['type' => 'integer'],
                'quantity' => ['type' => 'integer', 'minimum' => 1, 'maximum' => 100],
                'idempotency_key' => ['type' => 'string', 'maxLength' => 64],
                'user_id' => ['type' => 'integer'],
                'phone' => ['type' => 'string'],
            ]],
            ToolPermission::MANAGE_CART, ToolRisk::LOW_RISK_WRITE,
            fn (ToolContext $c, array $a) => $this->addToCart($c, $a));

        $this->register('update_cart', 'Set the quantity of one product in the customer cart (1-100). Reversible.', 'commerce',
            ['type' => 'object', 'required' => ['product_id', 'quantity'], 'properties' => [
                'product_id' => ['type' => 'integer'],
                'quantity' => ['type' => 'integer', 'minimum' => 1, 'maximum' => 100],
                'user_id' => ['type' => 'integer'],
                'phone' => ['type' => 'string'],
            ]],
            ToolPermission::MANAGE_CART, ToolRisk::LOW_RISK_WRITE,
            fn (ToolContext $c, array $a) => $this->updateCart($c, $a));

        $this->register('remove_from_cart', 'Remove one product from the customer cart. Reversible.', 'commerce',
            ['type' => 'object', 'required' => ['product_id'], 'properties' => [
                'product_id' => ['type' => 'integer'],
                'user_id' => ['type' => 'integer'],
                'phone' => ['type' => 'string'],
            ]],
            ToolPermission::MANAGE_CART, ToolRisk::LOW_RISK_WRITE,
            fn (ToolContext $c, array $a) => $this->removeFromCart($c, $a));

        $this->register('get_checkout_summary', 'Cart totals with live prices and availability, or the snapshot of a prepared checkout (pass checkout_id).', 'commerce',
            ['type' => 'object', 'properties' => [
                'checkout_id' => ['type' => 'integer'],
                'user_id' => ['type' => 'integer'],
                'phone' => ['type' => 'string'],
            ]],
            ToolPermission::MANAGE_CART, ToolRisk::READ,
            fn (ToolContext $c, array $a) => $this->getCheckoutSummary($c, $a));

        $this->register('create_checkout', 'Prepare a checkout from the customer cart: snapshot prices and availability into a PENDING record (status awaiting_confirmation). Places NO order — nothing is committed until confirm_checkout after explicit customer confirmation. Optional idempotency_key makes retries safe.', 'commerce',
            ['type' => 'object', 'properties' => [
                'idempotency_key' => ['type' => 'string', 'maxLength' => 64],
                'channel' => ['type' => 'string', 'enum' => ['whatsapp', 'website', 'pos']],
                'user_id' => ['type' => 'integer'],
                'phone' => ['type' => 'string'],
            ]],
            ToolPermission::MANAGE_CART, ToolRisk::LOW_RISK_WRITE,
            fn (ToolContext $c, array $a) => $this->createCheckout($c, $a));

        $this->register('confirm_checkout', 'Place a prepared checkout as a real order. REQUIRES customer_confirmed=true — only pass this after the customer has explicitly approved the order summary. Idempotent: retrying never creates a duplicate order.', 'commerce',
            ['type' => 'object', 'required' => ['checkout_id', 'customer_confirmed'], 'properties' => [
                'checkout_id' => ['type' => 'integer'],
                'customer_confirmed' => ['type' => 'boolean'],
            ]],
            ToolPermission::MANAGE_CART, ToolRisk::HIGH_RISK_WRITE,
            fn (ToolContext $c, array $a) => $this->confirmCheckout($c, $a));
    }
}
