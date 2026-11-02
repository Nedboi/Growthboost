<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * MerchantPreferences uses the SoftDeletes trait, but the original
 * create-table migration never added `deleted_at`. Every query on the
 * model injects `deleted_at IS NULL` and fails with "Unknown column"
 * (firstOrCreate/updateOrCreate in AIOptimizationController,
 * AILearningService, and the auto-publish gate in
 * SocialProductExtractionWorker). Backfill the column here.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('merchant_preferences')
            && ! Schema::hasColumn('merchant_preferences', 'deleted_at')) {
            Schema::table('merchant_preferences', function (Blueprint $table) {
                $table->softDeletes();
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('merchant_preferences')
            && Schema::hasColumn('merchant_preferences', 'deleted_at')) {
            Schema::table('merchant_preferences', function (Blueprint $table) {
                $table->dropSoftDeletes();
            });
        }
    }
};
