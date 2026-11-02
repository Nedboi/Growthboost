<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ai_usage', function (Blueprint $table) {
            $table->id();
            $table->uuid('uid')->unique();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('feature_type'); // seo_title, meta_description, product_description, blog, hashtags, keywords, image_alt, social_captions, call_to_action, posting_time, translation
            $table->string('model_used')->nullable(); // gpt-4, gpt-3.5-turbo, gemini-pro, etc.
            $table->integer('tokens_used')->default(0);
            $table->decimal('cost', 10, 6)->default(0);
            $table->string('input_type')->nullable(); // content, product, image_url, etc.
            $table->text('input_data')->nullable();
            $table->text('output_data')->nullable();
            $table->timestamps();

            $table->index(['tenant_id', 'feature_type']);
            $table->index('created_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ai_usage');
    }
};
