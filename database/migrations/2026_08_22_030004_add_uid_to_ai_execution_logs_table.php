<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The AiExecutionLog model assigns a uid on creation, but the original
 * ai_execution_logs migration predates that column. Adds it so worker
 * execution logging works.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('ai_execution_logs', function (Blueprint $table) {
            if (!Schema::hasColumn('ai_execution_logs', 'uid')) {
                $table->string('uid', 100)->index()->nullable();
            }
        });
    }

    public function down(): void
    {
        Schema::table('ai_execution_logs', function (Blueprint $table) {
            if (Schema::hasColumn('ai_execution_logs', 'uid')) {
                $table->dropColumn('uid');
            }
        });
    }
};