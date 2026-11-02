<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('business_ai_preferences', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignId('business_profile_id')->nullable()->constrained()->cascadeOnDelete();
            $table->string('voice_tone')->nullable();
            $table->integer('creativity_level')->default(5);
            $table->integer('formality_level')->default(5);
            $table->boolean('include_hashtags')->default(true);
            $table->boolean('include_emoji')->default(false);
            $table->boolean('optimize_for_engagement')->default(true);
            $table->string('content_language')->default('en');
            $table->string('content_timezone')->default('UTC');
            $table->integer('posting_frequency')->default(3);
            $table->json('target_platforms')->nullable();
            $table->json('content_categories')->nullable();
            $table->json('excluded_words')->nullable();
            $table->boolean('seo_optimized')->default(true);
            $table->boolean('social_sharing_enabled')->default(true);
            $table->timestamps();

            $table->index(['tenant_id', 'business_profile_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('business_ai_preferences');
    }
};