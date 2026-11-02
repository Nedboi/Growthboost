<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * AI Tool Execution Log (Phase 12).
 *
 * One row per AI tool call: granted, denied, failed or approval-pending.
 * Stores argument HASH (HMAC, tenant-salted) + sanitized reference keys only.
 * Never stores raw arguments, tokens, credentials or message bodies.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ai_tool_executions', function (Blueprint $table) {
            $table->id();
            $table->uuid('uid')->unique();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('worker', 60)->index();
            $table->string('tool_name', 80)->index();
            $table->string('arguments_hash', 64);
            $table->json('arguments_reference')->nullable();
            $table->string('execution_status', 30)->index();
            $table->string('result_summary')->nullable();
            $table->string('error_code', 60)->nullable();
            $table->string('error')->nullable();
            $table->integer('duration_ms')->default(0);
            $table->string('correlation_id')->nullable()->index();
            $table->uuid('approval_id')->nullable()->index();
            $table->timestamps();

            $table->index(['tenant_id', 'execution_status']);
            $table->index(['tenant_id', 'tool_name']);
            $table->index(['tenant_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ai_tool_executions');
    }
};
