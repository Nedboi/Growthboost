<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Milestone 10 — tool-execution replay + approval resolution.
 *
 * - replayed_from_id: links a re-execution to the original execution row
 *   (retry/replay control); nulled if the original is ever deleted.
 * - resolution / resolved_by / resolved_at: merchant decision recorded on an
 *   approval_pending row (approved | denied), claimed atomically so a pending
 *   approval can be resolved exactly once.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('ai_tool_executions', function (Blueprint $table) {
            $table->foreignId('replayed_from_id')
                ->nullable()
                ->constrained('ai_tool_executions')
                ->nullOnDelete();
            $table->string('resolution', 20)->nullable();
            $table->foreignId('resolved_by')
                ->nullable()
                ->constrained('users')
                ->nullOnDelete();
            $table->timestamp('resolved_at')->nullable();

            $table->index('replayed_from_id');
            $table->index(['tenant_id', 'execution_status', 'resolution']);
        });
    }

    public function down(): void
    {
        Schema::table('ai_tool_executions', function (Blueprint $table) {
            $table->dropConstrainedForeignId('replayed_from_id');
            $table->dropConstrainedForeignId('resolved_by');
            $table->dropIndex(['tenant_id', 'execution_status', 'resolution']);
            $table->dropColumn(['resolution', 'resolved_at']);
        });
    }
};