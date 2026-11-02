<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Milestone 7 — idempotency keys for checkout/order tools (gap B12).
 *
 * add_to_cart / create_checkout accept an optional caller-generated
 * idempotency_key. This column makes checkout deduplication RACE-SAFE:
 * the composite unique index (tenant_id, idempotency_key) means a
 * concurrent double-submit can never create two pending checkouts for
 * the same logical operation — the second insert fails and the handler
 * returns the existing checkout.
 *
 * Nullable by design: orders created by non-AI paths simply carry NULL,
 * and both MySQL and SQLite allow many NULLs in a unique index, so this
 * migration is backward-compatible with existing production rows.
 *
 * Rollback: down() drops the index and column only; no data is lost
 * beyond the key values themselves (retries after rollback fall back to
 * the cart-scoped pending-checkout reuse rule, which is code-level).
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('orders') || Schema::hasColumn('orders', 'idempotency_key')) {
            return;
        }

        Schema::table('orders', function (Blueprint $table) {
            $table->string('idempotency_key', 64)->nullable()->after('source');
            $table->unique(['tenant_id', 'idempotency_key'], 'orders_tenant_idempotency_unique');
        });
    }

    public function down(): void
    {
        if (! Schema::hasTable('orders') || ! Schema::hasColumn('orders', 'idempotency_key')) {
            return;
        }

        Schema::table('orders', function (Blueprint $table) {
            $table->dropUnique('orders_tenant_idempotency_unique');
            $table->dropColumn('idempotency_key');
        });
    }
};
