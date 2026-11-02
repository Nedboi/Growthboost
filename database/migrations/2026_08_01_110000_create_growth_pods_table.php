<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('growth_pods', function (Blueprint $table) {
            $table->id();
            $table->uuid('uid')->unique();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->string('name');
            $table->string('slug')->unique();
            $table->text('description')->nullable();
            $table->string('industry');
            $table->string('banner')->nullable();
            $table->string('icon')->nullable();
            $table->string('country');
            $table->string('state')->nullable();
            $table->string('city')->nullable();
            $table->enum('visibility', ['public', 'private', 'hidden'])->default('public');
            $table->unsignedInteger('member_count')->default(0);
            $table->foreignId('created_by')->constrained('users');
            $table->timestamps();
            $table->softDeletes();

            $table->index(['tenant_id', 'industry', 'visibility']);
            $table->index(['country', 'state', 'city']);
            $table->index('slug');
        });

        Schema::create('growth_pod_members', function (Blueprint $table) {
            $table->id();
            $table->uuid('uid')->unique();
            $table->foreignId('pod_id')->constrained('growth_pods')->cascadeOnDelete();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->enum('role', ['owner', 'admin', 'moderator', 'member'])->default('member');
            $table->timestamp('joined_at')->useCurrent();
            $table->timestamp('approved_at')->nullable();
            $table->timestamps();

            $table->index(['pod_id', 'tenant_id']);
            $table->index('user_id');
            $table->unique(['pod_id', 'user_id']);
        });

        Schema::create('growth_posts', function (Blueprint $table) {
            $table->id();
            $table->uuid('uid')->unique();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignId('pod_id')->constrained('growth_pods')->cascadeOnDelete();
            $table->foreignId('product_id')->nullable()->constrained('products')->nullOnDelete();
            $table->string('title');
            $table->text('caption')->nullable();
            $table->json('media')->nullable();
            $table->json('hashtags')->nullable();
            $table->enum('visibility', ['public', 'members_only', 'private'])->default('public');
            $table->unsignedInteger('likes')->default(0);
            $table->unsignedInteger('comments')->default(0);
            $table->unsignedInteger('shares')->default(0);
            $table->string('type', 20)->default('post');
            $table->string('status')->default('published');
            $table->timestamps();
            $table->softDeletes();

            $table->index(['tenant_id', 'pod_id']);
            $table->index(['pod_id', 'status']);
            $table->index('type');
        });

        Schema::create('growth_post_likes', function (Blueprint $table) {
            $table->id();
            $table->uuid('uid')->unique();
            $table->foreignId('post_id')->constrained('growth_posts')->cascadeOnDelete();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->timestamps();

            $table->index(['post_id', 'tenant_id']);
            $table->unique(['post_id', 'user_id']);
        });

        Schema::create('growth_post_comments', function (Blueprint $table) {
            $table->id();
            $table->uuid('uid')->unique();
            $table->foreignId('post_id')->constrained('growth_posts')->cascadeOnDelete();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->text('content');
            $table->unsignedInteger('likes')->default(0);
            $table->unsignedInteger('replies')->default(0);
            $table->string('status')->default('approved');
            $table->timestamps();
            $table->softDeletes();

            $table->index(['post_id', 'status']);
            $table->index('user_id');
        });

        Schema::create('growth_post_shares', function (Blueprint $table) {
            $table->id();
            $table->uuid('uid')->unique();
            $table->foreignId('post_id')->constrained('growth_posts')->cascadeOnDelete();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('platform')->nullable();
            $table->timestamps();

            $table->index(['post_id', 'platform']);
            $table->unique(['post_id', 'user_id', 'platform']);
        });

        Schema::create('growth_exchange_requests', function (Blueprint $table) {
            $table->id();
            $table->uuid('uid')->unique();
            $table->foreignId('tenant_one')->constrained('tenants')->cascadeOnDelete();
            $table->foreignId('tenant_two')->constrained('tenants')->cascadeOnDelete();
            $table->enum('status', ['pending', 'accepted', 'declined', 'completed', 'cancelled'])->default('pending');
            $table->text('message')->nullable();
            $table->timestamp('accepted_at')->nullable();
            $table->timestamp('completed_at')->nullable();
            $table->foreignId('requested_by')->constrained('users');
            $table->foreignId('accepted_by')->nullable()->constrained('users');
            $table->timestamps();

            $table->index(['tenant_one', 'tenant_two', 'status']);
            $table->index('status');
        });

        Schema::create('joint_campaigns', function (Blueprint $table) {
            $table->id();
            $table->uuid('uid')->unique();
            $table->string('title');
            $table->text('description')->nullable();
            $table->enum('campaign_type', ['audience_exchange', 'cross_promotion', 'bundle', 'affiliate', 'joint_marketing', 'co_branded'])->default('joint_marketing');
            $table->string('industry');
            $table->decimal('budget_per_business', 15, 2)->default(0);
            $table->unsignedInteger('minimum_businesses')->default(2);
            $table->unsignedInteger('maximum_businesses')->default(10);
            $table->enum('campaign_status', ['pending', 'funding', 'running', 'completed', 'cancelled', 'failed'])->default('pending');
            $table->json('platforms')->nullable();
            $table->json('content_templates')->nullable();
            $table->json('schedule')->nullable();
            $table->text('success_criteria')->nullable();
            $table->string('currency', 3)->default('USD');
            $table->foreignId('created_by')->constrained('users');
            $table->timestamps();
            $table->softDeletes();

            $table->index(['industry', 'campaign_status']);
            $table->index('campaign_status');
            $table->index('campaign_type');
        });

        Schema::create('joint_campaign_members', function (Blueprint $table) {
            $table->id();
            $table->uuid('uid')->unique();
            $table->foreignId('campaign_id')->constrained('joint_campaigns')->cascadeOnDelete();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->enum('payment_status', ['pending', 'paid', 'refunded', 'failed'])->default('pending');
            $table->decimal('contribution_amount', 15, 2)->default(0);
            $table->string('payment_reference')->nullable();
            $table->timestamp('paid_at')->nullable();
            $table->timestamp('joined_at')->useCurrent();
            $table->timestamps();
            $table->softDeletes();

            $table->index(['campaign_id', 'payment_status']);
            $table->unique(['campaign_id', 'tenant_id']);
        });

        Schema::create('merchant_matches', function (Blueprint $table) {
            $table->id();
            $table->uuid('uid')->unique();
            $table->foreignId('tenant_one')->constrained('tenants')->cascadeOnDelete();
            $table->foreignId('tenant_two')->constrained('tenants')->cascadeOnDelete();
            $table->decimal('match_score', 5, 2)->default(0);
            $table->text('reason')->nullable();
            $table->string('generated_by_ai', 50);
            $table->json('matching_factors')->nullable();
            $table->json('suggested_campaign')->nullable();
            $table->string('status')->default('pending');
            $table->timestamp('processed_at')->nullable();
            $table->timestamps();

            $table->index(['tenant_one', 'tenant_two', 'status']);
            $table->index(['tenant_one', 'match_score']);
            $table->unique(['tenant_one', 'tenant_two']);
        });

        Schema::create('merchant_profiles', function (Blueprint $table) {
            $table->id();
            $table->uuid('uid')->unique();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->string('store_category');
            $table->json('audience')->nullable();
            $table->json('target_location')->nullable();
            $table->decimal('average_product_price', 10, 2)->nullable();
            $table->unsignedInteger('followers')->default(0);
            $table->json('industries')->nullable();
            $table->json('business_goals')->nullable();
            $table->decimal('ai_score', 5, 2)->default(0);
            $table->decimal('trust_score', 5, 2)->default(0);
            $table->json('collaboration_history')->nullable();
            $table->json('campaign_experience')->nullable();
            $table->json('content_strategy')->nullable();
            $table->json('audience_overlap')->nullable();
            $table->json('competitor_analysis')->nullable();
            $table->timestamp('last_updated_at')->useCurrent();
            $table->timestamps();

            $table->index(['tenant_id', 'trust_score']);
            $table->index('ai_score');
            $table->unique('tenant_id');
        });

        Schema::create('campaign_payments', function (Blueprint $table) {
            $table->id();
            $table->uuid('uid')->unique();
            $table->foreignId('campaign_id')->constrained('joint_campaigns')->cascadeOnDelete();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->decimal('amount', 15, 2);
            $table->string('payment_method');
            $table->string('payment_reference')->nullable();
            $table->enum('status', ['pending', 'processing', 'completed', 'failed', 'refunded'])->default('pending');
            $table->json('payment_details')->nullable();
            $table->string('failure_reason')->nullable();
            $table->timestamp('processed_at')->nullable();
            $table->timestamps();

            $table->index(['campaign_id', 'status']);
            $table->index(['tenant_id', 'status']);
        });

        Schema::create('trust_scores', function (Blueprint $table) {
            $table->id();
            $table->uuid('uid')->unique();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->unsignedInteger('total_rank')->default(1);
            $table->unsignedInteger('response_rate_score')->default(0);
            $table->unsignedInteger('payment_history_score')->default(0);
            $table->unsignedInteger('collaboration_score')->default(0);
            $table->unsignedInteger('content_quality_score')->default(0);
            $table->decimal('overall_score', 5, 2)->default(0);
            $table->json('details')->nullable();
            $table->timestamp('calculated_at')->useCurrent();
            $table->timestamps();
            $table->softDeletes();

            $table->index(['overall_score', 'total_rank']);
            $table->unique('tenant_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('trust_scores');
        Schema::dropIfExists('campaign_payments');
        Schema::dropIfExists('merchant_profiles');
        Schema::dropIfExists('merchant_matches');
        Schema::dropIfExists('joint_campaign_members');
        Schema::dropIfExists('joint_campaigns');
        Schema::dropIfExists('growth_exchange_requests');
        Schema::dropIfExists('growth_post_shares');
        Schema::dropIfExists('growth_post_comments');
        Schema::dropIfExists('growth_post_likes');
        Schema::dropIfExists('growth_posts');
        Schema::dropIfExists('growth_pod_members');
        Schema::dropIfExists('growth_pods');
    }
};