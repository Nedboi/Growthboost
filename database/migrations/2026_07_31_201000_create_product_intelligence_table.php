<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('product_intelligence', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignId('product_id')->constrained()->cascadeOnDelete();
            $table->json('intelligence');
            $table->json('category_analysis')->nullable();
            $table->json('brand_analysis')->nullable();
            $table->json('price_intelligence')->nullable();
            $table->json('audience_insights')->nullable();
            $table->json('keyword_opportunities')->nullable();
            $table->json('competitor_mapping')->nullable();
            $table->json('seasonal_timing')->nullable();
            $table->json('color_analysis')->nullable();
            $table->json('tag_optimization')->nullable();
            $table->json('demand_forecasting')->nullable();
            $table->json('bundle_opportunities')->nullable();
            $table->json('cross_sell_opportunities')->nullable();
            $table->json('upsell_opportunities')->nullable();
            $table->integer('trending_score')->default(0);
            $table->integer('seo_score')->default(0);
            $table->integer('virality_score')->default(0);
            $table->integer('posting_difficulty')->default(50);
            $table->json('target_audience')->nullable();
            $table->json('best_posting_time')->nullable();
            $table->json('competitor_price_gap')->nullable();
            $table->decimal('profit_margin_estimate', 8, 2)->nullable();
            $table->decimal('inventory_turnover_rate', 8, 4)->nullable();
            $table->integer('engagement_potential')->default(50);
            $table->timestamp('next_analysis_at')->nullable();
            $table->timestamps();
            $table->softDeletes();

            $table->index(['tenant_id', 'product_id']);
            $table->index(['trending_score', 'seo_score']);
            $table->index('next_analysis_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('product_intelligence');
    }
};