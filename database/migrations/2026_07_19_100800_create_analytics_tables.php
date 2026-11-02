<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('analytics_events', function (Blueprint $table) {
            $table->id();
            $table->uuid('uid')->unique();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('event_type'); // post_published, post_engagement, follower_gained, click, etc.
            $table->string('platform')->nullable(); // facebook, instagram, website, etc.
            $table->string('resource_type')->nullable(); // social_post, content, etc.
            $table->unsignedBigInteger('resource_id')->nullable();
            $table->integer('value')->default(0); // count value
            $table->decimal('amount', 10, 4)->nullable(); // monetary value
            $table->json('metadata')->nullable();
            $table->timestamp('recorded_at')->nullable();
            $table->timestamps();

            $table->index(['tenant_id', 'event_type', 'recorded_at']);
            $table->index(['platform', 'event_type']);
        });

        Schema::create('post_analytics', function (Blueprint $table) {
            $table->id();
            $table->uuid('uid')->unique();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignId('content_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('social_post_id')->nullable()->constrained()->nullOnDelete();
            $table->string('platform');
            $table->string('post_external_id')->nullable();
            $table->integer('impressions')->default(0);
            $table->integer('reach')->default(0);
            $table->integer('likes')->default(0);
            $table->integer('shares')->default(0);
            $table->integer('comments')->default(0);
            $table->integer('clicks')->default(0);
            $table->integer('clicks_through')->default(0);
            $table->decimal('spend', 10, 4)->default(0);
            $table->timestamp('analytics_date')->nullable();
            $table->timestamps();

            $table->index(['tenant_id', 'platform', 'analytics_date']);
        });

        Schema::create('engagement_metrics', function (Blueprint $table) {
            $table->id();
            $table->uuid('uid')->unique();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->string('metric_type'); // followers_growth, engagement_rate, etc.
            $table->string('platform')->nullable();
            $table->integer('value')->default(0);
            $table->date('metric_date');
            $table->json('trend_data')->nullable();
            $table->timestamps();

            $table->index(['tenant_id', 'metric_type', 'metric_date']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('engagement_metrics');
        Schema::dropIfExists('post_analytics');
        Schema::dropIfExists('analytics_events');
    }
};
