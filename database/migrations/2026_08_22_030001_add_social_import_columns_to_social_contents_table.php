<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Adds import-lifecycle tracking to social_contents:
 *  - conversion_status mirrors the AI import queue states
 *    (queued | processing | ready_for_review | published | failed | duplicate | rejected)
 *  - duplicate detection bookkeeping
 *  - media provenance so we never re-host platform media illegally
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('social_contents', function (Blueprint $table) {
            if (!Schema::hasColumn('social_contents', 'conversion_status')) {
                $table->string('conversion_status', 30)->default('none')->index()->after('sync_status');
            }
            if (!Schema::hasColumn('social_contents', 'duplicate_checked_at')) {
                $table->timestamp('duplicate_checked_at')->nullable()->after('conversion_status');
            }
            if (!Schema::hasColumn('social_contents', 'duplicate_matches')) {
                $table->json('duplicate_matches')->nullable()->after('duplicate_checked_at');
            }
            if (!Schema::hasColumn('social_contents', 'media_storage')) {
                // reference = platform URL only (display as reference), imported = copied into
                // the tenant media library where platform permissions allow it.
                $table->string('media_storage', 20)->default('reference')->after('duplicate_matches');
            }
            if (!Schema::hasColumn('social_contents', 'local_media_path')) {
                $table->text('local_media_path')->nullable()->after('media_storage');
            }
        });
    }

    public function down(): void
    {
        Schema::table('social_contents', function (Blueprint $table) {
            foreach (['local_media_path', 'media_storage', 'duplicate_matches', 'duplicate_checked_at', 'conversion_status'] as $column) {
                if (Schema::hasColumn('social_contents', $column)) {
                    $table->dropColumn($column);
                }
            }
        });
    }
};