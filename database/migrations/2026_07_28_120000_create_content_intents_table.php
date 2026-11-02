<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('content_intents', function (Blueprint $table) {
            $table->id();
            $table->uuid('uid')->unique();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->string('title');
            $table->text('description')->nullable();
            $table->enum('primary_intent', [
                'product',
                'promotion',
                'brand_awareness',
                'engagement',
                'meme',
                'blog',
                'news',
                'testimonial',
                'educational',
                'event',
                'announcement',
                'recruitment',
            ]);
            $table->json('distribution_targets')->nullable();
            $table->json('target_platforms')->nullable();
            $table->json('target_audience')->nullable();
            $table->json('target_campaign')->nullable();
            $table->json('target_goal')->nullable();
            $table->timestamp('publish_window_start')->nullable();
            $table->timestamp('publish_window_end')->nullable();
            $table->timestamp('expiry_at')->nullable();
            $table->boolean('requires_approval')->default(false);
            $table->string('status')->default('draft');
            $table->timestamps();
            $table->softDeletes();

            $table->index(['tenant_id', 'primary_intent']);
            $table->index(['tenant_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('content_intents');
    }
};