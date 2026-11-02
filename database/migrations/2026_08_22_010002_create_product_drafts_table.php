<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('product_drafts', function (Blueprint $table) {
            $table->id();
            $table->string('uid', 100)->index()->nullable();
            $table->unsignedBigInteger('tenant_id')->index()->constrained('tenants')->cascadeOnDelete();
            $table->unsignedBigInteger('social_content_id')->nullable()->index()->constrained('social_contents')->cascadeOnDelete();
            
            $table->string('name')->nullable();
            $table->string('slug')->nullable();
            $table->text('description')->nullable();
            $table->text('short_description')->nullable();
            $table->string('category')->nullable();
            $table->string('subcategory')->nullable();
            $table->string('brand')->nullable();
            $table->decimal('price', 10, 2)->nullable();
            $table->decimal('regular_price', 10, 2)->nullable();
            $table->decimal('sale_price', 10, 2)->nullable();
            $table->string('currency', 3)->default('USD');
            $table->string('sku')->nullable();
            $table->integer('stock')->default(0);
            $table->json('images')->nullable();
            $table->json('variants')->nullable();
            $table->json('tags')->nullable();
            $table->json('attributes')->nullable();
            $table->json('sizes')->nullable();
            $table->json('colors')->nullable();
            $table->json('keywords')->nullable();
            $table->json('hashtags')->nullable();
            $table->json('confidence_scores')->nullable();
            $table->string('extraction_source')->nullable();
            $table->string('status')->default('draft');
            $table->string('product_type')->nullable();
            $table->string('external_id')->nullable();
            
            $table->timestamps();
            
            $table->index(['tenant_id', 'status']);
            $table->index(['tenant_id', 'name']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('product_drafts');
    }
};