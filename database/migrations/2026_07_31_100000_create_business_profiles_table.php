<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('business_profiles', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->string('business_name');
            $table->text('business_description')->nullable();
            $table->string('business_type');
            $table->string('industry')->nullable();
            $table->string('logo_path')->nullable();
            $table->json('target_audiences')->nullable();
            $table->json('business_goals')->nullable();
            $table->json('brand_personality')->nullable();
            $table->string('brand_voice')->nullable();
            $table->json('ai_preferences')->nullable();
            $table->boolean('delivery_available')->default(false);
            $table->decimal('delivery_radius', 10, 2)->nullable();
            $table->boolean('physical_store')->default(false);
            $table->boolean('online_only')->default(false);
            $table->string('timezone')->default('UTC');
            $table->string('locale')->default('en');
            $table->json('competitor_profiles')->nullable();
            $table->json('hashtag_library')->nullable();
            $table->json('content_strategy')->nullable();
            $table->string('health_score')->default(0);
            $table->timestamp('profile_completed_at')->nullable();
            $table->timestamps();
            $table->softDeletes();

            $table->index(['tenant_id', 'business_name']);
            $table->index('business_type');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('business_profiles');
    }
};