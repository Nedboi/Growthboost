<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ai_memory_banks', function (Blueprint $table) {
            $table->id();
            $table->uuid('uid')->unique();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->json('data')->nullable();
            $table->json('profile')->nullable();
            $table->json('preferences')->nullable();
            $table->json('campaign_history')->nullable();
            $table->json('performance_insights')->nullable();
            $table->json('best_practices')->nullable();
            $table->timestamp('last_accessed_at')->nullable();
            $table->timestamps();
            $table->softDeletes();

            $table->index('tenant_id');
        });

        Schema::create('ai_knowledge_vaults', function (Blueprint $table) {
            $table->id();
            $table->uuid('uid')->unique();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->string('title');
            $table->text('description')->nullable();
            $table->string('file_type');
            $table->string('file_path');
            $table->string('original_filename');
            $table->json('metadata')->nullable();
            $table->json('extracted_text')->nullable();
            $table->json('embeddings')->nullable();
            $table->integer('chunk_count')->default(1);
            $table->boolean('is_indexed')->default(false);
            $table->timestamp('indexed_at')->nullable();
            $table->timestamp('processed_at')->nullable();
            $table->timestamps();
            $table->softDeletes();

            $table->index(['tenant_id', 'file_type']);
            $table->index('is_indexed');
        });

        Schema::create('ai_events', function (Blueprint $table) {
            $table->id();
            $table->uuid('uid')->unique();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->string('type');
            $table->string('worker_type');
            $table->json('payload')->nullable();
            $table->string('status')->default('pending');
            $table->integer('priority')->default(5);
            $table->integer('attempt')->default(1);
            $table->string('correlation_id')->nullable();
            $table->timestamp('processed_at')->nullable();
            $table->text('error_message')->nullable();
            $table->timestamps();

            $table->index(['tenant_id', 'status']);
            $table->index(['type', 'worker_type']);
            $table->index('correlation_id');
        });

        Schema::create('ai_execution_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->string('worker_type');
            $table->string('task_type');
            $table->json('input')->nullable();
            $table->json('output')->nullable();
            $table->string('status')->default('pending');
            $table->integer('tokens_used')->default(0);
            $table->decimal('tokens_cost', 10, 6)->default(0);
            $table->integer('duration_ms')->default(0);
            $table->string('provider')->nullable();
            $table->string('model')->nullable();
            $table->text('error_message')->nullable();
            $table->timestamp('started_at');
            $table->timestamp('completed_at')->nullable();
            $table->timestamps();

            $table->index(['tenant_id', 'worker_type']);
            $table->index('status');
        });

        Schema::create('ai_recommendations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignId('content_id')->nullable()->constrained('contents')->nullOnDelete();
            $table->string('type');
            $table->string('title');
            $table->text('description');
            $table->integer('priority')->default(3);
            $table->string('status')->default('pending');
            $table->decimal('confidence', 5, 4)->default(0);
            $table->json('metadata')->nullable();
            $table->timestamp('applied_at')->nullable();
            $table->timestamps();

            $table->index(['tenant_id', 'status']);
            $table->index(['tenant_id', 'type']);
        });

        Schema::create('ai_analysis_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignId('content_id')->nullable()->constrained('contents')->nullOnDelete();
            $table->string('analysis_type');
            $table->json('analysis');
            $table->decimal('confidence', 5, 4)->default(0);
            $table->timestamp('processed_at');
            $table->timestamps();

            $table->index(['tenant_id', 'analysis_type']);
        });

        Schema::create('scheduled_contents', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignId('content_id')->constrained('contents')->cascadeOnDelete();
            $table->string('platform');
            $table->timestamp('scheduled_at');
            $table->string('status')->default('scheduled');
            $table->timestamp('published_at')->nullable();
            $table->timestamps();

            $table->index(['tenant_id', 'status']);
            $table->index('scheduled_at');
        });

        Schema::create('content_performances', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignId('content_id')->nullable()->constrained('contents')->nullOnDelete();
            $table->string('platform');
            $table->string('post_id');
            $table->string('status');
            $table->timestamp('published_at');
            $table->json('platform_response')->nullable();
            $table->integer('views')->default(0);
            $table->integer('likes')->default(0);
            $table->integer('comments')->default(0);
            $table->integer('shares')->default(0);
            $table->timestamps();

            $table->index(['tenant_id', 'platform']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('content_performances');
        Schema::dropIfExists('scheduled_contents');
        Schema::dropIfExists('ai_analysis_logs');
        Schema::dropIfExists('ai_recommendations');
        Schema::dropIfExists('ai_execution_logs');
        Schema::dropIfExists('ai_events');
        Schema::dropIfExists('ai_knowledge_vaults');
        Schema::dropIfExists('ai_memory_banks');
    }
};