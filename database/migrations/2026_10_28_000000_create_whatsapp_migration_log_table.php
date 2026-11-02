<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * WhatsApp connection migration log (Phase 2 / WhatsApp SaaS).
 *
 * Records the non-sensitive outcome of importing a WhatsApp Cloud API
 * connection from WhatsJet into GrowthBoost. Stores only identifiers and
 * status — NEVER secrets (access tokens, app secrets).
 *
 * Additive + idempotent: re-running the import command updates the same
 * row instead of duplicating it.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('whatsapp_migration_log', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete()->index();
            $table->string('phone_id', 64)->index();
            $table->string('waba_id', 64)->nullable();
            $table->string('business_number', 32)->nullable();
            $table->string('display_name', 100)->nullable();
            $table->string('source')->default('whatjet'); // 'whatjet' | 'manual' | 'oauth'
            $table->string('status', 20)->default('pending'); // pending|verified|failed|disconnected
            $table->text('error_message')->nullable();
            $table->timestamps();

            $table->unique(['tenant_id', 'phone_id'], 'wa_migration_log_tenant_phone_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('whatsapp_migration_log');
    }
};
