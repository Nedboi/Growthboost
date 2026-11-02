<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('service_level_plans', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('slug')->unique();
            $table->text('description')->nullable();
            $table->json('activities')->nullable();
            $table->integer('marketing_campaigns')->default(0);
            $table->integer('seo_articles')->default(0);
            $table->integer('social_posts')->default(0);
            $table->integer('upsell_campaigns')->default(0);
            $table->integer('cross_sell_campaigns')->default(0);
            $table->integer('inventory_reviews')->default(0);
            $table->integer('supplier_reviews')->default(0);
            $table->integer('pricing_reviews')->default(0);
            $table->integer('business_reports')->default(0);
            $table->integer('strategy_reviews')->default(0);
            $table->integer('bi_reports')->default(0);
            $table->integer('dead_stock_reviews')->default(0);
            $table->integer('customer_retention_campaigns')->default(0);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('service_level_targets', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->string('activity_type');
            $table->string('frequency');
            $table->integer('target_count')->default(0);
            $table->integer('completed_count')->default(0);
            $table->integer('missed_count')->default(0);
            $table->timestamp('period_start')->nullable();
            $table->timestamp('period_end')->nullable();
            $table->string('status')->default('pending');
            $table->timestamps();

            $table->index(['tenant_id', 'activity_type', 'status']);
            $table->index(['tenant_id', 'period_start', 'period_end']);
        });

        Schema::create('service_level_activity_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->string('activity_type');
            $table->string('worker_type');
            $table->string('activity_id')->nullable();
            $table->timestamp('scheduled_at')->nullable();
            $table->timestamp('executed_at')->nullable();
            $table->string('status')->default('pending');
            $table->integer('retry_count')->default(0);
            $table->boolean('approval_required')->default(false);
            $table->string('approval_status')->default('not_required');
            $table->text('error_message')->nullable();
            $table->decimal('business_impact', 10, 2)->default(0);
            $table->decimal('revenue_influenced', 10, 2)->default(0);
            $table->timestamps();

            $table->index(['tenant_id', 'activity_type', 'status']);
            $table->index(['tenant_id', 'executed_at']);
        });

        Schema::create('service_level_templates', function (Blueprint $table) {
            $table->id();
            $table->string('business_type');
            $table->string('name');
            $table->text('description')->nullable();
            $table->json('default_activities');
            $table->json('time_triggers');
            $table->json('event_triggers');
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->index(['business_type', 'is_active']);
        });

        Schema::create('service_level_reports', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->timestamp('report_date');
            $table->json('metrics');
            $table->integer('marketing_campaigns_completed')->default(0);
            $table->integer('seo_articles_completed')->default(0);
            $table->integer('social_posts_completed')->default(0);
            $table->integer('upsell_campaigns_completed')->default(0);
            $table->integer('cross_sell_campaigns_completed')->default(0);
            $table->integer('inventory_reviews_completed')->default(0);
            $table->integer('supplier_reviews_completed')->default(0);
            $table->integer('pricing_reviews_completed')->default(0);
            $table->integer('business_reports_completed')->default(0);
            $table->decimal('revenue_influenced', 12, 2)->default(0);
            $table->integer('recommendations_accepted')->default(0);
            $table->integer('recommendations_rejected')->default(0);
            $table->decimal('ai_productivity_score', 5, 2)->default(0);
            $table->timestamps();

            $table->index(['tenant_id', 'report_date']);
        });

        Schema::create('tenant_sle_preferences', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->time('working_hours_start')->default('09:00:00');
            $table->time('working_hours_end')->default('18:00:00');
            $table->json('business_days')->default('["monday","tuesday","wednesday","thursday","friday"]');
            $table->json('quiet_hours')->nullable();
            $table->integer('max_messages_per_day')->default(5);
            $table->integer('max_promotions_per_week')->default(2);
            $table->json('preferred_marketing_days')->nullable();
            $table->boolean('approval_required')->default(false);
            $table->json('business_holidays')->nullable();
            $table->integer('campaign_frequency')->default(1);
            $table->string('preferred_ai_activity_level')->default('medium');
            $table->timestamps();

            $table->index('tenant_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('tenant_sle_preferences');
        Schema::dropIfExists('service_level_reports');
        Schema::dropIfExists('service_level_templates');
        Schema::dropIfExists('service_level_activity_logs');
        Schema::dropIfExists('service_level_targets');
        Schema::dropIfExists('service_level_plans');
    }
};
