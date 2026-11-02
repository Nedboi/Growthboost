<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ai_opportunities', function (Blueprint $table) {
            $table->id();
            $table->uuid('uid')->unique();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->string('type');
            $table->integer('priority')->default(3);
            $table->decimal('confidence', 5, 4)->default(0);
            $table->string('title');
            $table->text('description');
            $table->text('reason');
            $table->json('recommended_action')->nullable();
            $table->decimal('estimated_impact', 10, 2)->default(0);
            $table->string('status')->default('pending');
            $table->timestamp('applied_at')->nullable();
            $table->timestamp('dismissed_at')->nullable();
            $table->timestamp('expires_at')->nullable();
            $table->timestamps();

            $table->index(['tenant_id', 'status', 'priority']);
            $table->index(['tenant_id', 'type']);
            $table->index(['type', 'status']);
        });

        Schema::create('ai_worker_runs', function (Blueprint $table) {
            $table->id();
            $table->uuid('uid')->unique();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->string('worker');
            $table->string('task');
            $table->string('input_reference')->nullable();
            $table->integer('execution_time_ms')->default(0);
            $table->string('model')->nullable();
            $table->integer('tokens_used')->default(0);
            $table->decimal('cost', 10, 6)->default(0);
            $table->string('result_status')->default('pending');
            $table->text('error')->nullable();
            $table->string('output_reference')->nullable();
            $table->timestamps();

            $table->index(['tenant_id', 'worker']);
            $table->index(['tenant_id', 'created_at']);
            $table->index(['worker', 'result_status']);
        });

        Schema::create('ai_customer_segments', function (Blueprint $table) {
            $table->id();
            $table->uuid('uid')->unique();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->string('segment_name');
            $table->json('customer_ids');
            $table->json('criteria');
            $table->integer('member_count')->default(0);
            $table->string('created_by')->nullable();
            $table->timestamp('expires_at')->nullable();
            $table->timestamps();

            $table->index(['tenant_id', 'segment_name']);
            $table->index(['tenant_id', 'created_at']);
        });

        Schema::create('ai_product_insights', function (Blueprint $table) {
            $table->id();
            $table->uuid('uid')->unique();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignId('product_id')->constrained()->cascadeOnDelete();
            $table->integer('views')->default(0);
            $table->integer('clicks')->default(0);
            $table->integer('cart_additions')->default(0);
            $table->integer('purchases')->default(0);
            $table->decimal('conversion_rate', 8, 4)->default(0);
            $table->integer('trending_score')->default(0);
            $table->json('recommendations')->nullable();
            $table->json('cross_sell_opportunities')->nullable();
            $table->json('upsell_opportunities')->nullable();
            $table->timestamp('last_analyzed_at')->nullable();
            $table->timestamps();

            $table->index(['tenant_id', 'product_id']);
            $table->index(['tenant_id', 'trending_score']);
            $table->index(['product_id', 'last_analyzed_at']);
        });

        Schema::create('ai_content_optimizations', function (Blueprint $table) {
            $table->id();
            $table->uuid('uid')->unique();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignId('content_id')->nullable()->constrained('contents')->nullOnDelete();
            $table->foreignId('social_post_id')->nullable()->constrained('social_posts')->nullOnDelete();
            $table->string('platform');
            $table->text('original_content');
            $table->text('optimized_content');
            $table->decimal('optimization_score', 5, 2)->default(0);
            $table->json('recommendations')->nullable();
            $table->json('platform_specific')->nullable();
            $table->string('status')->default('pending');
            $table->timestamp('applied_at')->nullable();
            $table->timestamps();

            $table->index(['tenant_id', 'platform']);
            $table->index(['tenant_id', 'status']);
            $table->index(['content_id']);
            $table->index(['social_post_id']);
        });

        Schema::create('ai_performance_metrics', function (Blueprint $table) {
            $table->id();
            $table->uuid('uid')->unique();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->string('metric_type');
            $table->timestamp('period_start')->nullable();
            $table->timestamp('period_end')->nullable();
            $table->json('value_before')->nullable();
            $table->json('value_after')->nullable();
            $table->decimal('improvement_percentage', 8, 2)->default(0);
            $table->decimal('ctr_before', 8, 4)->default(0);
            $table->decimal('ctr_after', 8, 4)->default(0);
            $table->decimal('engagement_before', 8, 4)->default(0);
            $table->decimal('engagement_after', 8, 4)->default(0);
            $table->decimal('revenue_before', 12, 2)->default(0);
            $table->decimal('revenue_after', 12, 2)->default(0);
            $table->timestamps();

            $table->index(['tenant_id', 'metric_type', 'period_start']);
            $table->index(['tenant_id', 'created_at']);
        });

        Schema::create('ai_recommendations_enhanced', function (Blueprint $table) {
            $table->id();
            $table->uuid('uid')->unique();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignId('product_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('customer_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('type');
            $table->string('title');
            $table->text('description');
            $table->integer('priority')->default(3);
            $table->decimal('confidence', 5, 4)->default(0);
            $table->json('metadata')->nullable();
            $table->json('related_products')->nullable();
            $table->json('related_customers')->nullable();
            $table->string('status')->default('pending');
            $table->timestamp('applied_at')->nullable();
            $table->timestamp('dismissed_at')->nullable();
            $table->timestamps();

            $table->index(['tenant_id', 'type', 'status']);
            $table->index(['tenant_id', 'priority']);
            $table->index(['product_id', 'type']);
        });

        Schema::create('ai_learning_records', function (Blueprint $table) {
            $table->id();
            $table->uuid('uid')->unique();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->string('event_type');
            $table->json('event_data');
            $table->string('action_type');
            $table->text('outcome_score_before');
            $table->text('outcome_score_after');
            $table->text('result_description')->nullable();
            $table->decimal('conversion_improvement', 8, 4)->default(0);
            $table->timestamps();

            $table->index(['tenant_id', 'event_type']);
            $table->index(['tenant_id', 'created_at']);
        });

        Schema::create('ai_memory_entries', function (Blueprint $table) {
            $table->id();
            $table->uuid('uid')->unique();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->string('category');
            $table->string('key');
            $table->longText('value')->nullable();
            $table->integer('ttl_days')->nullable();
            $table->timestamp('expires_at')->nullable();
            $table->timestamps();

            $table->index(['tenant_id', 'category']);
            $table->unique(['tenant_id', 'category', 'key']);
        });

        Schema::create('ai_experiment_results', function (Blueprint $table) {
            $table->id();
            $table->uuid('uid')->unique();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->string('experiment_name');
            $table->string('variant');
            $table->integer('impressions')->default(0);
            $table->integer('clicks')->default(0);
            $table->integer('conversions')->default(0);
            $table->decimal('revenue', 12, 2)->default(0);
            $table->decimal('ctr', 8, 4)->default(0);
            $table->decimal('conversion_rate', 8, 4)->default(0);
            $table->timestamps();

            $table->index(['tenant_id', 'experiment_name']);
            $table->index(['tenant_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ai_experiment_results');
        Schema::dropIfExists('ai_memory_entries');
        Schema::dropIfExists('ai_learning_records');
        Schema::dropIfExists('ai_recommendations_enhanced');
        Schema::dropIfExists('ai_performance_metrics');
        Schema::dropIfExists('ai_content_optimizations');
        Schema::dropIfExists('ai_product_insights');
        Schema::dropIfExists('ai_customer_segments');
        Schema::dropIfExists('ai_worker_runs');
        Schema::dropIfExists('ai_opportunities');
    }
};
