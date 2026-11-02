<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Social Product Imports
 *
 * Canonical mapping between a social post and the commerce product that was
 * created from it. Stores the canonical product URL returned by the commerce
 * provider (Nazmart / WooCommerce / future providers) so GrowthBoost can
 * always answer "this product originated from this social post" and display
 * the live product link.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('social_product_imports')) {
            return;
        }

        Schema::create('social_product_imports', function (Blueprint $table) {
            $table->id();
            $table->string('uid', 100)->index()->nullable();

            $table->unsignedBigInteger('tenant_id')->index()->constrained('tenants')->cascadeOnDelete();
            $table->unsignedBigInteger('social_content_id')->nullable()->index()->constrained('social_contents')->cascadeOnDelete();
            $table->unsignedBigInteger('product_draft_id')->nullable()->index();
            $table->unsignedBigInteger('product_id')->nullable()->index();

            // Commerce provider details
            $table->string('commerce_platform', 50)->nullable()->index(); // nazmart | woo-commerce | shopify | ...
            $table->string('commerce_product_id', 191)->nullable()->index();
            $table->text('product_url')->nullable();

            // Queue / lifecycle tracking
            // queued | processing | ready_for_review | published | failed | duplicate | rejected
            $table->string('status', 30)->default('queued')->index();

            $table->json('metadata')->nullable();
            $table->text('failure_reason')->nullable();

            $table->timestamp('published_at')->nullable();
            $table->timestamps();

            $table->unique(['tenant_id', 'social_content_id']);
            $table->index(['tenant_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('social_product_imports');
    }
};