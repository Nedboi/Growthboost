<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('nazmart_product_links', function (Blueprint $table) {
            $table->id();
            $table->uuid('uid')->index()->nullable();
            $table->unsignedBigInteger('tenant_id')->index();
            $table->unsignedBigInteger('nazmart_store_link_id')->index();
            $table->unsignedBigInteger('product_id')->nullable()->index(); // GB products.id (marketing copy)
            $table->unsignedBigInteger('social_post_id')->nullable()->index();
            $table->unsignedBigInteger('social_content_id')->nullable()->index();
            $table->string('nazmart_product_id', 64)->nullable();
            $table->string('nazmart_product_slug', 191)->nullable();
            $table->string('product_url', 500)->nullable();
            $table->json('payload')->nullable(); // merchant-provided product facts for creation
            $table->json('channel_statuses')->nullable(); // per-social-channel publication results
            $table->string('sync_status', 32)->default('pending'); // pending|synced|failed
            $table->timestamp('last_synced_at')->nullable();
            $table->text('last_error')->nullable();
            $table->timestamps();

            $table->unique(['nazmart_store_link_id', 'nazmart_product_id'], 'npl_store_product_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('nazmart_product_links');
    }
};
