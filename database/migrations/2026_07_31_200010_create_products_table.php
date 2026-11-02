<?php

namespace Database\Migrations;

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('products', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->string('sku')->unique()->nullable();
            $table->string('name');
            $table->string('slug')->nullable();
            $table->text('description')->nullable();
            $table->text('short_description')->nullable();
            $table->string('category')->nullable();
            $table->string('subcategory')->nullable();
            $table->string('brand')->nullable();
            $table->decimal('price', 10, 2);
            $table->decimal('regular_price')->nullable();
            $table->decimal('sale_price')->nullable();
            $table->decimal('cost_price')->nullable();
            $table->decimal('compare_price')->nullable();
            $table->string('currency', 3)->default('USD');
            $table->integer('stock')->default(0);
            $table->integer('min_stock')->default(0);
            $table->boolean('in_stock')->default(true);
            $table->boolean('backorders_allowed')->default(false);
            $table->string('status')->default('active');
            $table->integer('weight')->nullable();
            $table->string('dimensions')->nullable();
            $table->json('images')->nullable();
            $table->json('variants')->nullable();
            $table->json('tags')->nullable();
            $table->string('seo_title')->nullable();
            $table->string('seo_description')->nullable();
            $table->integer('views')->default(0);
            $table->integer('total_sold')->default(0);
            $table->json('intelligence')->nullable();
            $table->timestamp('last_intelligence_update')->nullable();
            $table->string('external_id')->nullable();
            $table->string('external_source')->nullable();
            $table->timestamps();
            $table->softDeletes();

            $table->index(['tenant_id', 'status']);
            $table->index(['tenant_id', 'category']);
            $table->index(['tenant_id', 'sku']);
            $table->index('price');
            $table->index('external_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('products');
    }
};