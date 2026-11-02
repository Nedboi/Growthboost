<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('tenant_brand_profile', function (Blueprint $table) {
            // Brand voice / content guidelines (Phase 4 — tenant-specific brand voice)
            $table->text('target_audience')->nullable()->after('about_business');
            $table->string('preferred_language', 10)->default('en')->after('target_audience');
            $table->text('regional_expressions')->nullable()->after('preferred_language');
            $table->string('tone', 50)->nullable()->after('regional_expressions'); // e.g. friendly, professional, bold, playful
            $table->text('vocabulary')->nullable()->after('tone'); // preferred words/phrases (JSON or comma-separated)
            $table->text('avoid_words')->nullable()->after('vocabulary'); // words/phrases to avoid
            $table->text('preferred_ctas')->nullable()->after('avoid_words'); // preferred calls to action
            $table->text('approved_product_claims')->nullable()->after('preferred_ctas'); // product facts/claims approved for use
            $table->text('preferred_content_formats')->nullable()->after('approved_product_claims'); // e.g. reels, carousels, stories
            $table->json('platform_formatting')->nullable()->after('preferred_content_formats'); // platform-specific preferences
        });
    }

    public function down(): void
    {
        Schema::table('tenant_brand_profile', function (Blueprint $table) {
            $table->dropColumn([
                'target_audience',
                'preferred_language',
                'regional_expressions',
                'tone',
                'vocabulary',
                'avoid_words',
                'preferred_ctas',
                'approved_product_claims',
                'preferred_content_formats',
                'platform_formatting',
            ]);
        });
    }
};
