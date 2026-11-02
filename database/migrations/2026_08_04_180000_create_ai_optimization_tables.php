<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // ai_recommendations table already created in 2026_07_28_100000_create_ai_infrastructure_tables
        // Add missing columns to existing ai_recommendations table
        if (Schema::hasTable('ai_recommendations')) {
            Schema::table('ai_recommendations', function (Blueprint $table) {
                if (! Schema::hasColumn('ai_recommendations', 'uid')) {
                    $table->uuid('uid')->unique()->after('id');
                }
                if (! Schema::hasColumn('ai_recommendations', 'product_id')) {
                    $table->foreignId('product_id')->nullable()->after('tenant_id')->constrained()->cascadeOnDelete();
                }
                if (! Schema::hasColumn('ai_recommendations', 'campaign_id')) {
                    $table->unsignedBigInteger('campaign_id')->nullable()->after('product_id');
                }
                if (! Schema::hasColumn('ai_recommendations', 'recommendation_type')) {
                    $table->string('recommendation_type')->nullable()->after('campaign_id');
                }
                if (! Schema::hasColumn('ai_recommendations', 'before_data')) {
                    $table->json('before_data')->nullable()->after('recommendation_type');
                }
                if (! Schema::hasColumn('ai_recommendations', 'after_data')) {
                    $table->json('after_data')->nullable()->after('before_data');
                }
                if (! Schema::hasColumn('ai_recommendations', 'seo_score')) {
                    $table->decimal('seo_score', 5, 2)->default(0)->after('after_data');
                }
                if (! Schema::hasColumn('ai_recommendations', 'smo_score')) {
                    $table->decimal('smo_score', 5, 2)->default(0)->after('seo_score');
                }
                if (! Schema::hasColumn('ai_recommendations', 'visibility_score')) {
                    $table->decimal('visibility_score', 5, 2)->default(0)->after('smo_score');
                }
                if (! Schema::hasColumn('ai_recommendations', 'engagement_score')) {
                    $table->decimal('engagement_score', 5, 2)->default(0)->after('visibility_score');
                }
                if (! Schema::hasColumn('ai_recommendations', 'reason')) {
                    $table->text('reason')->nullable()->after('engagement_score');
                }
                if (! Schema::hasColumn('ai_recommendations', 'expected_benefit')) {
                    $table->json('expected_benefit')->nullable()->after('reason');
                }
                if (! Schema::hasColumn('ai_recommendations', 'rejected_at')) {
                    $table->timestamp('rejected_at')->nullable()->after('applied_at');
                }
                if (! Schema::hasColumn('ai_recommendations', 'merchant_notes')) {
                    $table->text('merchant_notes')->nullable()->after('rejected_at');
                }
            });
        }

        Schema::create('ai_optimization_history', function (Blueprint $table) {
            $table->id();
            $table->uuid('uid')->unique();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->string('entity_type');
            $table->foreignId('entity_id');
            $table->string('optimization_type');
            $table->json('changes_made');
            $table->decimal('before_score', 5, 2);
            $table->decimal('after_score', 5, 2);
            $table->text('reason');
            $table->string('approved_by')->nullable();
            $table->timestamp('approved_at')->nullable();
            $table->timestamps();

            $table->index(['tenant_id', 'entity_type', 'optimization_type'], 'ai_opt_hist_tenant_type_idx');
        });

        Schema::create('seo_scores', function (Blueprint $table) {
            $table->id();
            $table->uuid('uid')->unique();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignId('product_id')->nullable()->constrained()->cascadeOnDelete();
            $table->decimal('overall_score', 5, 2);
            $table->decimal('title_score', 5, 2)->default(0);
            $table->decimal('meta_description_score', 5, 2)->default(0);
            $table->decimal('keyword_usage_score', 5, 2)->default(0);
            $table->decimal('image_alt_score', 5, 2)->default(0);
            $table->decimal('internal_linking_score', 5, 2)->default(0);
            $table->decimal('structured_data_score', 5, 2)->default(0);
            $table->json('keywords_found')->nullable();
            $table->text('recommendations')->nullable();
            $table->timestamp('scored_at')->nullable();
            $table->timestamps();

            $table->index(['tenant_id', 'product_id', 'scored_at'], 'seo_scores_tenant_prod_idx');
        });

        Schema::create('social_scores', function (Blueprint $table) {
            $table->id();
            $table->uuid('uid')->unique();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->string('platform');
            $table->decimal('engagement_score', 5, 2);
            $table->decimal('reach_score', 5, 2);
            $table->decimal('visibility_score', 5, 2);
            $table->decimal('conversion_score', 5, 2);
            $table->json('metrics')->nullable();
            $table->text('recommendations')->nullable();
            $table->timestamp('scored_at')->nullable();
            $table->timestamps();

            $table->index(['tenant_id', 'platform', 'scored_at'], 'social_scores_tenant_plat_idx');
        });

        Schema::create('visibility_scores', function (Blueprint $table) {
            $table->id();
            $table->uuid('uid')->unique();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignId('product_id')->nullable()->constrained()->cascadeOnDelete();
            $table->decimal('overall_score', 5, 2);
            $table->decimal('impressions_score', 5, 2)->default(0);
            $table->decimal('clicks_score', 5, 2)->default(0);
            $table->decimal('ctr_score', 5, 2)->default(0);
            $table->decimal('sales_score', 5, 2)->default(0);
            $table->decimal('wishlist_score', 5, 2)->default(0);
            $table->decimal('cart_score', 5, 2)->default(0);
            $table->json('performance_data')->nullable();
            $table->text('recommendations')->nullable();
            $table->timestamp('scored_at')->nullable();
            $table->timestamps();

            $table->index(['tenant_id', 'product_id', 'scored_at'], 'vis_scores_tenant_prod_idx');
        });

        Schema::create('content_quality_scores', function (Blueprint $table) {
            $table->id();
            $table->uuid('uid')->unique();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignId('post_id')->nullable()->constrained('social_posts')->cascadeOnDelete();
            $table->decimal('overall_score', 5, 2);
            $table->decimal('readability_score', 5, 2)->default(0);
            $table->decimal('grammar_score', 5, 2)->default(0);
            $table->decimal('cta_score', 5, 2)->default(0);
            $table->decimal('hashtag_score', 5, 2)->default(0);
            $table->decimal('emoji_score', 5, 2)->default(0);
            $table->json('improvements_made')->nullable();
            $table->text('recommendations')->nullable();
            $table->timestamp('scored_at')->nullable();
            $table->timestamps();

            $table->index(['tenant_id', 'post_id', 'scored_at'], 'cq_scores_tenant_post_idx');
        });

        Schema::create('ai_learning_logs', function (Blueprint $table) {
            $table->id();
            $table->uuid('uid')->unique();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->string('event_type');
            $table->json('event_data');
            $table->string('action_taken');
            $table->string('merchant_approval');
            $table->decimal('outcome_score_before', 5, 2)->default(0);
            $table->decimal('outcome_score_after', 5, 2)->default(0);
            $table->text('result_description')->nullable();
            $table->timestamps();

            $table->index(['tenant_id', 'event_type', 'created_at']);
        });

        Schema::create('merchant_preferences', function (Blueprint $table) {
            $table->id();
            $table->uuid('uid')->unique();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->string('branding_style');
            $table->string('tone_of_voice');
            $table->json('preferred_platforms');
            $table->json('content_frequency');
            $table->string('emoji_preference');
            $table->string('hashtag_preference');
            $table->string('cta_preference');
            $table->json('excluded_keywords')->nullable();
            $table->json('preferred_keywords')->nullable();
            $table->boolean('auto_publish_enabled')->default(false);
            $table->integer('auto_publish_delay_hours')->default(24);
            $table->timestamps();

            $table->index(['tenant_id', 'branding_style']);
        });

        Schema::create('campaign_performance', function (Blueprint $table) {
            $table->id();
            $table->uuid('uid')->unique();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->unsignedBigInteger('campaign_id');
            $table->decimal('impressions', 15, 2)->default(0);
            $table->decimal('clicks', 15, 2)->default(0);
            $table->decimal('ctr', 8, 4)->default(0);
            $table->decimal('conversions', 15, 2)->default(0);
            $table->decimal('conversion_rate', 8, 4)->default(0);
            $table->decimal('cost', 15, 2)->default(0);
            $table->decimal('roi', 8, 2)->default(0);
            $table->decimal('engagement_score', 5, 2)->default(0);
            $table->json('platform_performance')->nullable();
            $table->timestamp('measured_at')->nullable();
            $table->timestamps();

            $table->index(['tenant_id', 'campaign_id', 'measured_at'], 'camp_perf_tenant_camp_idx');
        });

        Schema::create('optimization_reports', function (Blueprint $table) {
            $table->id();
            $table->uuid('uid')->unique();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->string('entity_type');
            $table->foreignId('entity_id');
            $table->decimal('seo_score_before', 5, 2)->default(0);
            $table->decimal('seo_score_after', 5, 2)->default(0);
            $table->decimal('smo_score_before', 5, 2)->default(0);
            $table->decimal('smo_score_after', 5, 2)->default(0);
            $table->decimal('visibility_improvement', 5, 2)->default(0);
            $table->decimal('expected_engagement_lift', 5, 2)->default(0);
            $table->json('recommendations')->nullable();
            $table->timestamp('generated_at')->nullable();
            $table->timestamps();

            $table->index(['tenant_id', 'entity_type', 'entity_id'], 'opt_reports_tenant_entity_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('optimization_reports');
        Schema::dropIfExists('campaign_performance');
        Schema::dropIfExists('merchant_preferences');
        Schema::dropIfExists('ai_learning_logs');
        Schema::dropIfExists('content_quality_scores');
        Schema::dropIfExists('visibility_scores');
        Schema::dropIfExists('social_scores');
        Schema::dropIfExists('seo_scores');
        Schema::dropIfExists('ai_optimization_history');
        Schema::dropIfExists('ai_recommendations');
    }
};
