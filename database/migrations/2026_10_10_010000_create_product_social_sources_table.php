<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Product Social Sources (source provenance).
 *
 * Canonical answer to "which social post created this product?":
 * product_id -> social_media_item_id (social_contents.id) with the source
 * platform slug (instagram|facebook|tiktok) and the platform-native media id
 * (platform_post_id). Written once at publish time, tenant-scoped, one
 * product per post (matches isConverted semantics).
 *
 * This is provenance storage only — queue/lifecycle tracking stays in
 * social_product_imports; product creation stays in the existing
 * SocialProductPublishWorker -> connector -> Product path.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('product_social_sources')) {
            return;
        }

        Schema::create('product_social_sources', function (Blueprint $table) {
            $table->id();
            $table->string('uid', 100)->index()->nullable();

            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->foreignId('product_id')->constrained('products')->cascadeOnDelete();
            $table->foreignId('social_media_item_id')->constrained('social_contents')->cascadeOnDelete();

            $table->string('platform', 50)->index();
            $table->string('external_media_id', 191)->index();

            $table->timestamps();

            $table->unique(['tenant_id', 'social_media_item_id']);
            // Explicit short name: the auto-generated one exceeds MySQL's
            // 64-character identifier limit and breaks the migration.
            $table->unique(
                ['tenant_id', 'product_id', 'social_media_item_id'],
                'pss_tenant_product_item_unique'
            );
            $table->index(['tenant_id', 'platform']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('product_social_sources');
    }
};
