<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('content_platform_versions', function (Blueprint $table) {
            $table->id();
            $table->uuid('uid')->unique();
            $table->foreignId('content_id')->constrained()->cascadeOnDelete();
            $table->string('platform'); // facebook, instagram, linkedin, x, tiktok, google_business, website_blog, website_product, website_news
            $table->string('title')->nullable();
            $table->text('content')->nullable();
            $table->text('excerpt')->nullable();
            $table->text('caption')->nullable();
            $table->json('hashtags')->nullable();
            $table->json('platform_data')->nullable(); // platform-specific data
            $table->enum('status', ['pending', 'scheduled', 'published', 'failed'])->default('pending');
            $table->string('external_id')->nullable();
            $table->timestamp('published_at')->nullable();
            $table->timestamp('scheduled_at')->nullable();
            $table->text('error_message')->nullable();
            $table->timestamps();

            $table->index(['content_id', 'platform']);
            $table->index('status');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('content_platform_versions');
    }
};
