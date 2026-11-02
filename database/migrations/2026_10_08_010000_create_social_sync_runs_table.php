<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Phase 4 — per-run observability for social inbound sync.
 *
 * One row per (account × trigger): what ran, what happened, how many
 * items were new vs already known. Powers the sync-health dashboard and
 * lets merchants distinguish "nothing new" from "broken".
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('social_sync_runs')) {
            return;
        }

        Schema::create('social_sync_runs', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('tenant_id')->index();
            $table->unsignedBigInteger('social_account_id')->index();
            $table->string('platform', 50)->index();
            // hourly | webhook | manual | backfill
            $table->string('trigger', 20)->default('hourly')->index();
            // success | partial | error | skipped
            $table->string('status', 20)->default('success')->index();
            $table->unsignedInteger('items_found')->default(0);
            $table->unsignedInteger('items_new')->default(0);
            $table->unsignedInteger('items_existing')->default(0);
            $table->unsignedInteger('pages_walked')->default(0);
            $table->text('error_message')->nullable();
            $table->timestamp('started_at')->nullable();
            $table->timestamp('finished_at')->nullable();
            $table->timestamps();

            $table->index(['tenant_id', 'platform', 'created_at']);
            $table->index(['social_account_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('social_sync_runs');
    }
};
