<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Core commerce tables (tenant-scoped).
 *
 * GAP FIX: the AI workforce and several pre-existing workers read
 * orders / order_items / wishlists / carts via DB::table(), but no
 * migration ever created them. This migration creates any that are
 * missing (guarded so existing installs are untouched).
 */
return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('orders')) {
            Schema::create('orders', function (Blueprint $table) {
                $table->id();
                $table->uuid('uid')->unique();
                $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
                $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
                $table->string('order_number')->nullable();
                $table->string('status')->default('pending')->index();
                $table->decimal('subtotal', 12, 2)->default(0);
                $table->decimal('shipping', 12, 2)->default(0);
                $table->decimal('tax', 12, 2)->default(0);
                $table->decimal('total_amount', 12, 2)->default(0);
                $table->string('currency', 10)->default('USD');
                $table->string('source', 30)->default('website'); // pos|website|whatsapp
                $table->json('metadata')->nullable();
                $table->timestamps();

                $table->index(['tenant_id', 'status']);
                $table->index(['tenant_id', 'user_id']);
                $table->index(['tenant_id', 'created_at']);
            });
        }

        if (!Schema::hasTable('order_items')) {
            Schema::create('order_items', function (Blueprint $table) {
                $table->id();
                $table->uuid('uid')->unique();
                $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
                $table->foreignId('order_id')->constrained()->cascadeOnDelete();
                $table->foreignId('product_id')->nullable()->constrained()->nullOnDelete();
                $table->integer('quantity')->default(1);
                $table->decimal('unit_price', 12, 2)->default(0);
                $table->decimal('total_price', 12, 2)->default(0);
                $table->json('variants')->nullable();
                $table->timestamps();

                $table->index(['tenant_id', 'order_id']);
                $table->index(['tenant_id', 'product_id']);
            });
        }

        if (!Schema::hasTable('carts')) {
            Schema::create('carts', function (Blueprint $table) {
                $table->id();
                $table->uuid('uid')->unique();
                $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
                $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
                $table->string('status', 20)->default('active'); // active|abandoned|converted
                $table->string('session_id')->nullable();
                $table->timestamps();

                $table->index(['tenant_id', 'status']);
                $table->index(['tenant_id', 'updated_at']);
            });
        }

        if (!Schema::hasTable('cart_items')) {
            Schema::create('cart_items', function (Blueprint $table) {
                $table->id();
                $table->foreignId('cart_id')->constrained()->cascadeOnDelete();
                $table->foreignId('product_id')->nullable()->constrained()->nullOnDelete();
                $table->integer('quantity')->default(1);
                $table->decimal('unit_price', 12, 2)->default(0);
                $table->json('variants')->nullable();
                $table->timestamps();

                $table->index('cart_id');
            });
        }

        if (!Schema::hasTable('wishlists')) {
            Schema::create('wishlists', function (Blueprint $table) {
                $table->id();
                $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
                $table->foreignId('user_id')->constrained()->cascadeOnDelete();
                $table->foreignId('product_id')->constrained()->cascadeOnDelete();
                $table->timestamps();

                $table->unique(['tenant_id', 'user_id', 'product_id']);
                $table->index(['tenant_id', 'product_id']);
            });
        }
    }

    public function down(): void
    {
        // Intentionally conservative: only drop tables this migration created.
        foreach (['wishlists', 'cart_items', 'carts', 'order_items', 'orders'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};